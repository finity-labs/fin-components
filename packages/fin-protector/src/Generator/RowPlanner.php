<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Registry\PackageLocator;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Roles\PermissionRows;
use Illuminate\Contracts\Container\Container;
use Throwable;

/**
 * Which permission rows a run makes, as one plan per guard, and the write
 * of those plans.
 *
 * The guards are those of the panels, each once, in the panels' order. A
 * guard's keys are the ones the role editor offers on it, so a run creates
 * exactly the rows a save with every box ticked would. A key the editor
 * draws disabled gets no row and is carried with its reason. Nothing is
 * planned on a guard no panel is on.
 *
 * The container makes the planner on the scoped registry and its tree. The
 * row run takes one from withoutPolicies(), on a registry of its own that
 * asks no policy.
 */
final class RowPlanner
{
    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly PermissionTree $tree,
        private readonly PermissionRows $rows,
    ) {}

    /**
     * A planner on a registry of its own that asks no policy, and on a tree
     * of that registry: reading it loads no policy class and reads no
     * policy file. Nothing is bound: the scoped registry and the scoped
     * tree stay as they are, and each call makes another planner.
     */
    public static function withoutPolicies(Container $container): self
    {
        $registry = $container->make(PermissionRegistry::class, ['inspectsPolicies' => false]);

        return new self(
            $registry,
            new PermissionTree($registry, $container->make(PackageLocator::class)),
            $container->make(PermissionRows::class),
        );
    }

    /**
     * The registry the planner reads, for whoever has to resolve a name
     * against the same reading.
     */
    public function registry(): PermissionRegistry
    {
        return $this->registry;
    }

    /**
     * One plan per guard. It reads only.
     *
     * The state of the database is asked once. Where rows cannot be read,
     * every plan carries that state and its reason, and nothing else is
     * asked of the database.
     *
     * With $models the plans hold only what the resources of those models
     * name: a page, a widget and a custom permission belong to no model. A
     * model is named by its class, and a resource whose model class does
     * not exist by its own class, without regard to case.
     *
     * @param  list<string>|null  $models  null for every key
     *
     * @return list<RowPlan>
     */
    public function plan(?array $models = null): array
    {
        [$state, $reason] = $this->rows->state();

        /** @var array<string, list<string>> $panels guard => its panels */
        $panels = [];

        foreach (Filament::getPanels() as $panel) {
            $panels[$panel->getAuthGuard()][] = (string) $panel->getId();
        }

        if ($state !== RowsState::Ready) {
            return array_map(static fn (int|string $guard): RowPlan => new RowPlan((string) $guard, $state, $reason), array_keys($panels));
        }

        $entries = $this->entries($models);
        $named = $models === null ? null : self::names($entries);
        $plans = [];

        foreach ($panels as $guard => $ids) {
            $guard = (string) $guard;
            $keys = $this->tree->offered($guard);
            $refused = $this->tree->disabled($guard);

            if ($named !== null) {
                $keys = array_values(array_filter($keys, static fn (string $key): bool => isset($named[$key])));
                $refused = array_filter($refused, static fn (int|string $key): bool => isset($named[$key]), ARRAY_FILTER_USE_KEY);
            }

            // The editor draws an ability whose key came out empty as a box with no name, so the tree has no name to hand over. It is refused under the empty key.
            if (self::holdsAnEmptyKey($entries, $ids)) {
                $refused[''] = ['empty', null];
            }

            $found = $this->rows->look($keys, $guard);

            $plans[] = new RowPlan($guard, RowsState::Ready, null, $found['due'], $found['own'], $found['twins'], $refused);
        }

        return $plans;
    }

    /**
     * Creates the rows that are due, for every guard in one transaction,
     * and hands the plans back as they went: what was created, what another
     * request had created since, and what turned out to be stored in
     * another spelling.
     *
     * Where the write is refused, no row of the call is left and every plan
     * says why, on one line. Nothing is thrown on. Plans with nothing due
     * send no statement.
     *
     * @param  list<RowPlan>  $plans
     *
     * @return list<RowPlan>
     */
    public function apply(array $plans): array
    {
        $due = [];

        foreach ($plans as $plan) {
            if ($plan->state === RowsState::Ready && $plan->due !== []) {
                $due[$plan->guard] = $plan->due;
            }
        }

        $done = [];

        if ($due !== []) {
            try {
                $done = $this->rows->create($due);
            } catch (Throwable $thrown) {
                $reason = self::oneLine($thrown->getMessage());
                $reason = $reason === '' ? $thrown::class : $reason;

                return array_map(static fn (RowPlan $plan): RowPlan => $plan->with(failed: $reason), $plans);
            }
        }

        return array_map(static function (RowPlan $plan) use ($done): RowPlan {
            if ($plan->state !== RowsState::Ready) {
                return $plan;
            }

            $went = $done[$plan->guard] ?? ['created' => [], 'existed' => [], 'twins' => []];

            return $plan->with(created: $went['created'], existed: $went['existed'], twins: $plan->twins + $went['twins']);
        }, $plans);
    }

    /**
     * The registry's entries a run is about: all of them, or the resources
     * of the named models.
     *
     * @param  list<string>|null  $models
     *
     * @return list<EntityEntry>
     */
    private function entries(?array $models): array
    {
        if ($models === null) {
            return $this->registry->entities();
        }

        $wanted = array_map(self::spelled(...), $models);

        return array_values(array_filter($this->registry->entities(), static fn (EntityEntry $entry): bool => $entry->entity->type === EntityType::Resource
            && in_array(self::spelled($entry->entity->model ?? $entry->entity->class), $wanted, true)));
    }

    /**
     * Every name the entries hold: their keys, and the names the registry
     * refused as a key.
     *
     * @param  list<EntityEntry>  $entries
     *
     * @return array<int|string, true>
     */
    private static function names(array $entries): array
    {
        $names = [];

        foreach ($entries as $entry) {
            foreach ($entry->keys as $key) {
                $names[$key] = true;
            }

            foreach ($entry->refused as $refusal) {
                if ($refusal['key'] !== null) {
                    $names[$refusal['key']] = true;
                }
            }
        }

        return $names;
    }

    /**
     * Whether one of the entries, on one of the panels, has an ability
     * whose key came out empty.
     *
     * @param  list<EntityEntry>  $entries
     * @param  list<string>  $panels
     */
    private static function holdsAnEmptyKey(array $entries, array $panels): bool
    {
        foreach ($entries as $entry) {
            if (! in_array($entry->entity->panel, $panels, true)) {
                continue;
            }

            foreach ($entry->refused as $refusal) {
                if ($refusal['reason'] === 'empty') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * A class name as it is compared: in lower case, with no leading
     * backslash.
     */
    private static function spelled(string $class): string
    {
        return strtolower(ltrim($class, '\\'));
    }

    /**
     * A text of someone else's on one line.
     */
    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}

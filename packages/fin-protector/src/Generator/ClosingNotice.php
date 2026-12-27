<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * What a run says when it closes resources: how many resources were open
 * to every panel user and get their first policy in force, and how many
 * roles hold at least one of their permissions. It is said so that nobody
 * finds out from a locked-out user that a screen is closed now.
 *
 * A resource counts where its model had no policy in force before the run
 * and has one after it. A resource is one entry of the registry, a class on
 * a panel, so one class on two panels counts twice. The package's own Roles
 * resource never counts: it is closed until the role model has a policy, so
 * a first policy opens it and closes nothing.
 *
 * A real run counts by what the fresh process answered, as the run itself
 * read it. A dry run counts by the plans, by a rule that gives the number
 * the real run prints. Nothing is asked and nothing is remembered: it reads
 * the roles and writes nothing.
 */
final class ClosingNotice
{
    private const CLOSES = [
        PlanLines::RUN => ['This run closes 1 resource that was open to every panel user.', 'This run closes %d resources that were open to every panel user.'],
        PlanLines::DRY_RUN => ['A run would close 1 resource that is open to every panel user.', 'A run would close %d resources that are open to every panel user.'],
    ];

    private const ROLES_HOLD = '%d of %d %s %s at least one of their permissions.';

    private const NO_ROLE_HOLDS = 'No role holds any of their permissions.';

    private const ROLES_NOT_COUNTED = 'The roles were not counted: %s.';

    private const HOLD_NONE = 'Roles that hold none: %s.';

    private const NOT_COUNTED = 'What this run closes could not be counted: %s.';

    private const GUESS_NOT_READ = 'What a run would close could not be counted: the host\'s policy guess could not be read.';

    public function __construct(
        private readonly PolicyPlanner $planner,
        private readonly PlanLines $lines,
        private readonly PermissionRegistrar $registrar,
    ) {}

    /**
     * The notice's sentences, in the order they are printed: none where the
     * run closes nothing. A run that is no dry run counts by the answer it
     * hands over, and nothing with none: in production no file is written,
     * no process is asked, and the command does not come here.
     *
     * @param  string  $mode  the kind of run, one of PlanLines' three
     * @param  list<PolicyPlan>  $plans  the policy plans; in a real run as they went
     * @param  RegistrationPlan  $registration  the registration; a dry run counts by it
     * @param  list<RowPlan>  $rows  the row plans as they were made, before the run created any row
     * @param  array{checked: bool, reason: string|null, inForce: array<string, bool>}|null  $answer  a real run's reading of the fresh process: whether it answered, why not, and for each model asked about whether its policy is the one in force. Null in a dry run
     *
     * @return list<array{text: string, quiet: bool}> quiet: the sentence is shown only to a run that asks for more
     */
    public function sentences(string $mode, array $plans, RegistrationPlan $registration, array $rows, ?array $answer = null): array
    {
        $open = $this->open($plans);

        if ($open === []) {
            return [];
        }

        $dry = $mode === PlanLines::DRY_RUN;

        if ($dry) {
            foreach ($open as $item) {
                if (self::createsAtTarget($item['plan'], $registration) && in_array($item['plan']->model, $registration->unread, true)) {
                    return [self::sentence(self::GUESS_NOT_READ)];
                }
            }

            $closed = array_filter($open, static fn (array $item): bool => self::wouldBeInForce($item['plan'], $registration));
        } else {
            $answer ??= ['checked' => true, 'reason' => null, 'inForce' => []];
            $asked = array_filter($open, static fn (array $item): bool => array_key_exists($item['plan']->model, $answer['inForce']));

            if (! $answer['checked']) {
                return $asked === [] ? [] : [self::sentence(sprintf(self::NOT_COUNTED, rtrim((string) $answer['reason'], '.')))];
            }

            $closed = array_filter($asked, static fn (array $item): bool => $answer['inForce'][$item['plan']->model]);
        }

        /** @var list<EntityEntry> $entries */
        $entries = array_merge([], ...array_column($closed, 'entries'));

        if ($entries === []) {
            return [];
        }

        [$one, $several] = self::CLOSES[$dry ? PlanLines::DRY_RUN : PlanLines::RUN];

        return [
            self::sentence(count($entries) === 1 ? $one : sprintf($several, count($entries))),
            ...$this->roles($entries, $rows),
        ];
    }

    /**
     * The models that had no policy in force when the plans were made and
     * whose policy has a file, each with the resources that were open: its
     * entries on every panel, less the package's own Roles resource and a
     * class that extends it, and less a resource on a panel with strict
     * authorization: a missing policy refuses everyone there. A model that
     * is left with no entry is not among them.
     *
     * @param  list<PolicyPlan>  $plans
     *
     * @return list<array{plan: PolicyPlan, entries: list<EntityEntry>}>
     */
    private function open(array $plans): array
    {
        $byModel = [];

        foreach ($this->planner->models() as $model => $entries) {
            $byModel[self::named((string) $model)] = $entries;
        }

        $open = [];

        foreach ($plans as $plan) {
            if ($plan->gave !== null || $plan->policy === null || $plan->file === null) {
                continue;
            }

            $entries = array_values(array_filter(
                $byModel[self::named($plan->model)] ?? [],
                static fn (EntityEntry $entry): bool => ! is_a($entry->entity->class, RoleResource::class, true)
                    && ! Filament::getPanel($entry->entity->panel)->isAuthorizationStrict(),
            ));

            if ($entries !== []) {
                $open[] = ['plan' => $plan, 'entries' => $entries];
            }
        }

        return $open;
    }

    /**
     * Whether a run creates the policy at the target of an app model, where
     * a naming rule finds it and no call is planned for it: Laravel's own
     * rule, or the host's guess.
     */
    public static function createsAtTarget(PolicyPlan $plan, RegistrationPlan $registration): bool
    {
        return $plan->action === PlanAction::Create && $registration->of($plan->model) === null;
    }

    /**
     * A dry run's rule: whether the plans bring the model's policy into
     * force. Its call is due, or is there in a provider the run lists, and
     * neither is blocked; or the run creates the policy where a naming rule
     * finds it. A model that waits is not in force when the run ends. A
     * policy that is there, is not in force and gets no call stays as it
     * is.
     */
    public static function wouldBeInForce(PolicyPlan $plan, RegistrationPlan $registration): bool
    {
        foreach (array_keys($registration->waiting) as $waiting) {
            if (self::named((string) $waiting) === self::named($plan->model)) {
                return false;
            }
        }

        return $registration->bringsIntoForce($plan->model) || self::createsAtTarget($plan, $registration);
    }

    /**
     * The sentences about the roles: how many of the roles on the guards of
     * the closed resources' panels hold at least one of those resources'
     * permissions, and for a run that asks for more, the roles that hold
     * none.
     *
     * A role holds a permission by the id of the key's own row, as the row
     * plans read it before the run created any: a row in another spelling
     * is not the key's, and a row the run made was held by nobody before.
     * Every team's roles count.
     *
     * @param  list<EntityEntry>  $entries  the closed resources
     * @param  list<RowPlan>  $rows
     *
     * @return list<array{text: string, quiet: bool}>
     */
    private function roles(array $entries, array $rows): array
    {
        foreach ($rows as $plan) {
            if ($plan->state !== RowsState::Ready) {
                return [self::sentence(sprintf(self::ROLES_NOT_COUNTED, (string) $this->lines->whyNoRows($plan)))];
            }
        }

        $holders = 0;
        $none = [];

        try {
            foreach ($this->idsByGuard($entries, $rows) as $guard => $ids) {
                foreach ($this->rolesOf((string) $guard, $ids) as $role) {
                    if ($role['holds']) {
                        $holders++;
                    } else {
                        $none[] = $role['name'];
                    }
                }
            }
        } catch (Throwable $thrown) {
            $reason = Text::oneLine($thrown->getMessage());

            return [self::sentence(sprintf(self::ROLES_NOT_COUNTED, rtrim($reason === '' ? $thrown::class : $reason, '.')))];
        }

        if ($holders === 0) {
            $sentences = [self::sentence(self::NO_ROLE_HOLDS)];
        } else {
            $roles = $holders + count($none);

            $sentences = [self::sentence(sprintf(self::ROLES_HOLD, $holders, $roles, $roles === 1 ? 'role' : 'roles', $holders === 1 ? 'holds' : 'hold'))];
        }

        if ($none !== []) {
            $sentences[] = self::sentence(sprintf(self::HOLD_NONE, implode(', ', $none)), quiet: true);
        }

        return $sentences;
    }

    /**
     * The guards of the panels that offer the closed resources, in the
     * panels' order, each with the ids of those resources' own rows on it.
     * A guard with no id is among them: its roles are counted, and none of
     * them holds one.
     *
     * @param  list<EntityEntry>  $entries
     * @param  list<RowPlan>  $rows
     *
     * @return array<string, list<int|string>>
     */
    private function idsByGuard(array $entries, array $rows): array
    {
        $own = [];

        foreach ($rows as $plan) {
            $own[$plan->guard] = $plan->own;
        }

        $byGuard = [];

        foreach (Filament::getPanels() as $panel) {
            $guard = (string) $panel->getAuthGuard();

            foreach ($entries as $entry) {
                if ($entry->entity->panel !== (string) $panel->getId()) {
                    continue;
                }

                $byGuard[$guard] ??= [];

                foreach ($entry->keys as $key) {
                    if (isset($own[$guard][$key])) {
                        $byGuard[$guard][$own[$guard][$key]] = $own[$guard][$key];
                    }
                }
            }
        }

        return array_map('array_values', $byGuard);
    }

    /**
     * The roles of one guard by name, each with whether it holds one of the
     * rows. One query, with no scope added.
     *
     * @param  list<int|string>  $ids
     *
     * @return list<array{name: string, holds: bool}>
     */
    private function rolesOf(string $guard, array $ids): array
    {
        $query = $this->registrar->getRoleClass()::query()->where('guard_name', $guard);

        if ($ids !== []) {
            $query->withExists(['permissions as holds_one' => static fn (Builder $permissions): Builder => $permissions->whereKey($ids)]);
        }

        $roles = [];

        foreach ($query->orderBy('name')->orderBy($query->getModel()->getKeyName())->get() as $role) {
            $roles[] = ['name' => (string) $role->getAttribute('name'), 'holds' => $ids !== [] && (bool) $role->getAttribute('holds_one')];
        }

        return $roles;
    }

    /**
     * @return array{text: string, quiet: bool}
     */
    private static function sentence(string $text, bool $quiet = false): array
    {
        return ['text' => $text, 'quiet' => $quiet];
    }

    /**
     * A class name as it is compared: in lower case, with no leading
     * backslash.
     */
    private static function named(string $class): string
    {
        return strtolower(ltrim($class, '\\'));
    }
}

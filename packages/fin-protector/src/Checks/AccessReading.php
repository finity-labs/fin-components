<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use Closure;
use Filament\Facades\Filament;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\ResourceConfiguration;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use FinityLabs\FinProtector\Data\Collision;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Enums\AccessState;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Registry\AccessInspector;
use FinityLabs\FinProtector\Registry\KeyResolver;
use FinityLabs\FinProtector\Registry\PanelContext;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use Throwable;

/**
 * What is to say of the pages and the widgets: whose permission nothing asks
 * for, and where the RequiresPermission trait cannot do its work. What a
 * listed class asks is read from its entry, as the editor reads it. What the
 * trait asks for is worked out as a request does it. No statement is sent.
 *
 * A finding can come back more than once, for a class on several panels. The
 * checker keeps each once.
 */
final class AccessReading
{
    private const THE_TRAIT = 'RequiresPermission trait';

    private const NOTHING_CHECKS = 'nothing checks %s, so %s';

    private const SAYS_YES = '%s() answers yes to everyone and does not check %s, so %s';

    /** What an open page and an open widget mean. */
    private const OPEN_PAGE = 'it is open to every panel user';

    private const OPEN_WIDGET = 'everyone who opens a page with it sees it';

    private const ADD_IT = 'add the '.self::THE_TRAIT;

    private const ADD_IT_INSTEAD = 'take its %s() out and '.self::ADD_IT;

    private const ONE_OF_YOUR_OWN = 'put a %s of your own in its place, which extends it and has the '.self::THE_TRAIT.', or accept the finding';

    private const NOT_CALLED = 'its %s() stands in place of the '.self::THE_TRAIT.'\'s and does not ask it, so nothing checks %s';

    private const CALL_IT = 'call static::hasPermission() in it';

    private const DOES_NOT_CHECK = 'its %s() does not check %s';

    private const MISPLACED = 'the '.self::THE_TRAIT.' is for a page or a widget and has no box here, so only a super admin gets in';

    private const ON_THE_RESOURCE = 'take the trait off and add the ability on %s';

    private const NO_BOX = 'its '.self::THE_TRAIT.' asks for %s, and the editor has no box for it, so no role can be given it there';

    private const NOT_EXCLUDED = 'take the class out of exclude in config/fin-protector.php, or take the trait off';

    private const NOT_SKIPPED = 'take the panel out of exclude_panels in config/fin-protector.php, or take the trait off';

    private const LIST_THE_KEY = 'list the key under custom in config/fin-protector.php, or take the trait off';

    private const ANOTHER_KEY = 'its '.self::THE_TRAIT.' asks for %s, and the editor shows %s';

    private const PIN_THE_KEY = 'pin %s with keys: on its attribute or under overrides in config/fin-protector.php';

    private const IN_A_CLUSTER = 'it is in %s, which the '.self::THE_TRAIT.' closes, and nothing closes the page itself';

    private const ADD_IT_TOO = self::ADD_IT.' to the page too, or accept the finding';

    /** In a sentence in place of a key that can be no permission. The registry says that of it. */
    private const ITS_PERMISSION = 'its permission';

    /** @var array<string, array<class-string, string|null>> by panel. Kept, because the answer runs code of the app's pages. */
    private array $withTheTrait = [];

    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly AccessInspector $inspector,
        private readonly KeyResolver $keys,
        private readonly PanelContext $context,
    ) {}

    /**
     * The warnings.
     *
     * @return list<CheckFinding>
     */
    public function findings(): array
    {
        $listed = $this->listed();
        $findings = [];

        foreach ($listed as $class => $entries) {
            array_push($findings, ...$this->ofListed($class, $entries));
        }

        foreach (Filament::getPanels() as $panel) {
            array_push($findings, ...$this->context->within($panel, fn (): array => [
                ...$this->ofTheTrait($panel, $listed),
                ...$this->inClosedClusters($panel, $listed),
            ]));
        }

        return $findings;
    }

    /**
     * The notes: the listed classes with a rule of their own that names no
     * key. Whether it is as good as the permission is not for a reading of
     * its source to say.
     *
     * @return list<CheckFinding>
     */
    public function notes(): array
    {
        $notes = [];

        foreach ($this->listed() as $class => $entries) {
            $own = self::inState($entries, AccessState::OwnRule);

            if ($own !== []) {
                $notes[] = new CheckFinding(CheckType::OwnCheck, $class, sprintf(self::DOES_NOT_CHECK, $own[0]->access?->method, self::keysOf($own)));
            }
        }

        return $notes;
    }

    /**
     * The keys that open more than one class where one of them has no box
     * for it. The trait on that class asks for its key all the same, so a
     * role that was given it for the other one gets into both, and the
     * registry, which lists what has a box, knows one side at most. A key the
     * app lists under custom for one such class alone is that class's box.
     *
     * @return array<string, Collision> key => the collision, with everything that claims it
     */
    public function shared(): array
    {
        $owners = $asking = $shared = [];

        foreach ($this->registry->entities() as $entry) {
            foreach ($entry->keys as $key) {
                $owners[$key][$entry->entity->model ?? $entry->entity->class] = true;
            }
        }

        foreach (Filament::getPanels() as $panel) {
            $this->context->within($panel, function () use ($panel, &$asking): void {
                foreach (array_keys($this->withTheTrait[$panel->getId()] ??= $this->withTheTrait($panel)) as $class) {
                    foreach (array_filter($this->askedOf($class), is_string(...)) as $key) {
                        $asking[$key][$class] = true;
                    }
                }
            });
        }

        $custom = (array) config('fin-protector.custom');

        foreach ($asking as $key => $classes) {
            $key = (string) $key;
            $claims = [...$owners[$key] ?? [], ...$classes];

            // Each of them has a box for it: the registry has seen them all.
            if (count($claims) === count($owners[$key] ?? [])) {
                continue;
            }

            $byHand = array_filter($this->registry->find($key)->sources ?? [], static fn (string $source): bool => $source === 'config' || str_starts_with($source, 'plugin:'));

            if (count($claims) > 1 || ($byHand !== [] && ! array_key_exists($key, $custom))) {
                $shared[$key] = new Collision(CollisionType::SameKey, [$key], [...array_keys($claims), ...array_values($byHand)]);
            }
        }

        return $shared;
    }

    /**
     * The pages and the widgets the registry lists.
     *
     * @return array<class-string, non-empty-list<EntityEntry>> each class with its entry on every panel
     */
    private function listed(): array
    {
        $listed = [];

        foreach ($this->registry->entities() as $entry) {
            if ($entry->entity->type !== EntityType::Resource) {
                $listed[$entry->entity->class][] = $entry;
            }
        }

        return $listed;
    }

    /**
     * What nothing asks for: Filament's own method decides, or one that says
     * yes to everybody, or one that stands in the trait's place. A class has
     * one finding, with every key it has where they differ by panel.
     *
     * @param  class-string  $class
     * @param  non-empty-list<EntityEntry>  $entries
     *
     * @return list<CheckFinding>
     */
    private function ofListed(string $class, array $entries): array
    {
        $findings = [];
        $entity = $entries[0]->entity;
        $open = self::inState($entries, AccessState::Open);
        $access = ($open[0] ?? null)?->access;
        $replaced = self::inState($entries, AccessState::TraitReplaced);

        if ($access !== null) {
            $isOpen = $entity->type === EntityType::Widget ? self::OPEN_WIDGET : self::OPEN_PAGE;

            $findings[] = new CheckFinding(
                CheckType::NotEnforced,
                $class,
                str_starts_with($access->class, 'Filament\\')
                    ? sprintf(self::NOTHING_CHECKS, self::keysOf($open), $isOpen)
                    : sprintf(self::SAYS_YES, $access->method, self::keysOf($open), $isOpen),
                match (true) {
                    $entity->package !== null => sprintf(self::ONE_OF_YOUR_OWN, $entity->type->value),
                    $access->class === $class => sprintf(self::ADD_IT_INSTEAD, $access->method),
                    // A parent's method can stay: the trait asks it too.
                    default => self::ADD_IT,
                },
            );
        }

        if ($replaced !== []) {
            $findings[] = $this->notCalled($class, (string) $replaced[0]->access?->method, self::keysOf($replaced));
        }

        return $findings;
    }

    private function notCalled(string $class, string $method, string $key): CheckFinding
    {
        return new CheckFinding(CheckType::TraitNotCalled, $class, sprintf(self::NOT_CALLED, $method, $key), self::CALL_IT);
    }

    /**
     * The classes of the panel with the trait, listed or not: whether the
     * trait is asked where the registry did not look, whether it can be
     * there at all, and whether the editor has a box for what it asks. Asked
     * with the panel current.
     *
     * @param  array<class-string, non-empty-list<EntityEntry>>  $listed
     *
     * @return list<CheckFinding>
     */
    private function ofTheTrait(Panel $panel, array $listed): array
    {
        $findings = [];

        foreach ($this->withTheTrait[$panel->getId()] ??= $this->withTheTrait($panel) as $class => $resource) {
            $asked = $this->askedOf($class);
            $view = $asked['view'] ?? null;

            // The registry reads no class it does not list.
            $report = isset($listed[$class]) ? null : self::attempt(fn () => $this->inspector->inspect($class, $view));

            if ($report?->state === AccessState::TraitReplaced) {
                $findings[] = $this->notCalled($class, $report->method, $view ?? self::ITS_PERMISSION);
            }

            if (KeyResolver::hasNoBox($class)) {
                $findings[] = new CheckFinding(CheckType::MisplacedTrait, $class, self::MISPLACED, sprintf(self::ON_THE_RESOURCE, $resource ?? 'the resource'));

                continue;
            }

            $shown = $this->shownOn($panel, $listed[$class] ?? []);

            foreach (array_diff_assoc(array_filter($asked, is_string(...)), $shown) as $ability => $key) {
                if (isset($shown[$ability])) {
                    $findings[] = new CheckFinding(CheckType::NoBox, $class, sprintf(self::ANOTHER_KEY, $key, $shown[$ability]), sprintf(self::PIN_THE_KEY, $shown[$ability]));
                } elseif ($this->registry->find($key) === null) {
                    $findings[] = new CheckFinding(CheckType::NoBox, $class, sprintf(self::NO_BOX, $key), match (true) {
                        in_array($class, KeyResolver::listOf('exclude'), true) => self::NOT_EXCLUDED,
                        self::isSkipped($panel) => self::NOT_SKIPPED,
                        default => self::LIST_THE_KEY,
                    });
                }
            }
        }

        return $findings;
    }

    /**
     * The pages of the panel that are not listed, that ask nobody, and that
     * stand in a cluster with the trait. Filament asks the cluster for its
     * own address and its menu entry alone. A page the config leaves out is
     * left alone. One that cannot be read has a method of its own, and what
     * that asks is not known.
     *
     * @param  array<class-string, non-empty-list<EntityEntry>>  $listed
     *
     * @return list<CheckFinding>
     */
    private function inClosedClusters(Panel $panel, array $listed): array
    {
        $findings = [];

        foreach (self::isSkipped($panel) ? [] : self::pagesOf($panel) as $page) {
            if (isset($listed[$page]) || in_array($page, KeyResolver::listOf('exclude'), true)) {
                continue;
            }

            $cluster = self::attempt(function () use ($page): ?string {
                $cluster = $this->inspector->inspect($page, null)->state === AccessState::Open ? $page::getCluster() : null;

                return $cluster !== null && AccessInspector::usesTrait($cluster) ? $cluster : null;
            });

            if ($cluster !== null) {
                $findings[] = new CheckFinding(CheckType::OpenInCluster, $page, sprintf(self::IN_A_CLUSTER, $cluster), self::ADD_IT_TOO);
            }
        }

        return $findings;
    }

    /**
     * Every class with the trait that the panel shows or opens, each with the
     * resource a resource's own page belongs to. Asked with the panel
     * current. A list that cannot be asked is passed over: where the class
     * is read at all, the registry says so.
     *
     * @return array<class-string, string|null>
     */
    private function withTheTrait(Panel $panel): array
    {
        $classes = [];
        $pages = self::pagesOf($panel);

        foreach ([...$panel->getResources(), ...array_map(static fn (ResourceConfiguration $configuration): string => $configuration->getResource(), $panel->getResourceConfigurations())] as $resource) {
            $classes[$resource] = null;
            $own = self::attempt(static fn (): array => array_map(static fn (PageRegistration $registration): string => $registration->getPage(), array_values($resource::getPages()))) ?? [];
            $pages = [...$pages, ...$own];

            $classes += array_fill_keys($own, $resource);
            $classes += array_fill_keys(self::named(self::attempt(static fn (): array => $resource::getWidgets()) ?? []), null);
        }

        $classes += array_fill_keys([
            ...$pages,
            ...array_merge(...array_map(self::widgetsOf(...), array_values(array_unique($pages)))),
            ...self::named(self::attempt($panel->getWidgets(...)) ?? []),
            // Pages no panel lists, so their keys have no box.
            ...array_filter([$panel->getProfilePage(), $panel->getTenantProfilePage(), $panel->getTenantRegistrationPage()], is_string(...)),
            // What only a discovery class of the app's lists.
            ...array_map(static fn (EntityEntry $entry): string => $entry->entity->class, array_filter($this->registry->entities(), static fn (EntityEntry $entry): bool => $entry->entity->panel === $panel->getId())),
        ], null);

        $withTheTrait = [];

        foreach ($classes as $class => $resource) {
            if (self::attempt(static fn (): bool => class_exists((string) $class) && AccessInspector::usesTrait((string) $class)) === true) {
                $withTheTrait[(string) $class] = $resource;
            }
        }

        return $withTheTrait;
    }

    /**
     * @return list<string>
     */
    private static function pagesOf(Panel $panel): array
    {
        return array_values([...$panel->getPages(), ...array_map(static fn (PageConfiguration $configuration): string => $configuration->getPage(), $panel->getPageConfigurations())]);
    }

    /**
     * The widgets a page shows, as the registry asks it.
     *
     * @return list<string>
     */
    private static function widgetsOf(string $page): array
    {
        $named = [];

        foreach (self::attempt(static fn (): array => PanelDiscovery::widgetsOf($page)) ?? [] as $widgets) {
            array_push($named, ...self::named(self::attempt($widgets) ?? []));
        }

        return $named;
    }

    /**
     * @param  array<mixed>  $widgets  a class can hand back anything
     *
     * @return list<string>
     */
    private static function named(array $widgets): array
    {
        return array_values(array_filter(array_map(static fn (mixed $widget): mixed => $widget instanceof WidgetConfiguration ? $widget->widget : $widget, $widgets), is_string(...)));
    }

    /**
     * The keys the trait asks for on the current panel, by the way a request
     * takes: ability => key, null where the key can be no permission. None
     * for a class that has no box for itself.
     *
     * @return array<string, string|null>
     */
    private function askedOf(string $class): array
    {
        return KeyResolver::hasNoBox($class) ? [] : $this->keys->keys($class, is_a($class, Widget::class, true) ? EntityType::Widget : EntityType::Page);
    }

    /**
     * The keys the editor shows for the class on that panel.
     *
     * @param  list<EntityEntry>  $entries
     *
     * @return array<string, string>
     */
    private function shownOn(Panel $panel, array $entries): array
    {
        foreach ($entries as $entry) {
            if ($entry->entity->panel === $panel->getId()) {
                return $entry->keys;
            }
        }

        return [];
    }

    private static function isSkipped(Panel $panel): bool
    {
        return in_array($panel->getId(), KeyResolver::listOf('exclude_panels'), true);
    }

    /**
     * @param  list<EntityEntry>  $entries
     *
     * @return list<EntityEntry>
     */
    private static function inState(array $entries, AccessState $state): array
    {
        return array_values(array_filter($entries, static fn (EntityEntry $entry): bool => $entry->access?->state === $state));
    }

    /**
     * The view key of a class, or each of them where it differs by panel.
     *
     * @param  list<EntityEntry>  $entries
     */
    private static function keysOf(array $entries): string
    {
        return implode(', ', array_unique(array_map(static fn (EntityEntry $entry): string => $entry->keys['view'] ?? self::ITS_PERMISSION, $entries)));
    }

    /**
     * One question to a class of the app's. A throw costs that one answer.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $question
     *
     * @return TReturn|null
     */
    private static function attempt(Closure $question): mixed
    {
        try {
            return $question();
        } catch (Throwable) {
            return null;
        }
    }
}

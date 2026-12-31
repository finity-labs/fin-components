<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Contracts\ResolvesGroups;
use FinityLabs\FinProtector\Contracts\ResolvesLabels;
use FinityLabs\FinProtector\Data\Collision;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Data\Permission;
use FinityLabs\FinProtector\Editor\EditorSettings;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use FinityLabs\FinProtector\Support\KeyRules;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Contracts\Container\Container;
use LogicException;
use Throwable;

/**
 * Every permission the panels offer, read from code. Built on the first
 * read, in the language of that moment, and kept only as long as this
 * object lives, which is one request or one job. It reads no role, no user
 * and no table, and writes nothing. A page of the app's that is asked for
 * its widgets runs its own code for the answer. One made with
 * $inspectsPolicies false asks no policy, so every entry's policy is null
 * and no policy class is loaded. It reads no page's and no widget's own
 * check either, so access is null as well.
 */
final class PermissionRegistry
{
    /** @var array<string, array{entities: list<EntityEntry>, permissions: array<string, Permission>, findings: list<Finding>, collisions: list<Collision>, heads: array<string, string>}> by locale */
    private array $built = [];

    /** @var array<string, true> by locale, while it is being read in that language */
    private array $reading = [];

    public function __construct(
        private readonly Container $container,
        private readonly PanelContext $context,
        private readonly PolicyInspector $policies,
        private readonly bool $inspectsPolicies = true,
    ) {}

    /**
     * Every key, for a seeder.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->build()['permissions']);
    }

    /**
     * One entry per key.
     *
     * @return array<string, Permission>
     */
    public function permissions(): array
    {
        return $this->build()['permissions'];
    }

    public function find(string $key): ?Permission
    {
        return $this->build()['permissions'][$key] ?? null;
    }

    /**
     * One entry per class per panel, for the screen.
     *
     * @return list<EntityEntry>
     */
    public function entities(): array
    {
        return $this->build()['entities'];
    }

    /**
     * Mistakes in declarations and in the config. The developer's business.
     *
     * @return list<Finding>
     */
    public function findings(): array
    {
        return $this->build()['findings'];
    }

    /**
     * Permissions claimed by more than one source. These change what a
     * checkbox does.
     *
     * @return list<Collision>
     */
    public function collisions(): array
    {
        return $this->build()['collisions'];
    }

    /**
     * Drops what was built, so the next read builds again. For a test or a
     * command that changes the config or the panels between two reads.
     */
    public function forget(): void
    {
        $this->built = [];
    }

    /**
     * The word over each of Filament's twelve columns, by ability, in
     * LabelResolver::ABILITIES order, from the label resolver the config
     * names. For the editor, so it is not on the facade.
     *
     * @internal
     *
     * @return array<string, string>
     */
    public function standardAbilityLabels(): array
    {
        return $this->build()['heads'];
    }

    /**
     * @return array{entities: list<EntityEntry>, permissions: array<string, Permission>, findings: list<Finding>, collisions: list<Collision>, heads: array<string, string>}
     */
    private function build(): array
    {
        $locale = $this->container->make('translator')->getLocale();

        if (isset($this->built[$locale])) {
            return $this->built[$locale];
        }

        // A page's list of widgets, or a declared label, that asks for the permissions would be read again without end. In another language it is another reading, which comes to its own.
        if (isset($this->reading[$locale])) {
            throw new LogicException('The permissions were asked for while they are being read.');
        }

        $this->reading[$locale] = true;

        try {
            return $this->built[$locale] = $this->read();
        } finally {
            unset($this->reading[$locale]);
        }
    }

    /**
     * @return array{entities: list<EntityEntry>, permissions: array<string, Permission>, findings: list<Finding>, collisions: list<Collision>, heads: array<string, string>}
     */
    private function read(): array
    {
        $findings = [];
        $resolvers = config('fin-protector.resolvers');

        // A name under resolvers that is none of the four would otherwise do nothing in silence.
        if (! is_array($resolvers)) {
            $findings[] = new Finding(FindingType::InvalidValue, 'resolvers', ['layer' => 'config', 'field' => 'resolvers', 'expected' => 'array']);
        } else {
            foreach (array_diff(array_keys($resolvers), ['discovery', 'keys', 'groups', 'labels']) as $unknown) {
                $findings[] = new Finding(FindingType::UnknownArgument, 'resolvers', ['layer' => 'config', 'argument' => $unknown]);
            }
        }

        $host = $this->container->make(HostResolver::class);
        $discovery = $host->make('discovery', DiscoversPermissions::class, PanelDiscovery::class, $findings);
        $builder = $host->make('keys', BuildsPermissionKeys::class, KeyBuilder::class, $findings);
        $groups = $host->make('groups', ResolvesGroups::class, GroupResolver::class, $findings);
        $labels = $host->make('labels', ResolvesLabels::class, LabelResolver::class, $findings);

        // The template and the two case settings belong to the package's own builder. A host's builder replaces all three.
        if ($builder instanceof KeyBuilder) {
            foreach ($builder->problems() as [$field, $expected]) {
                $findings[] = new Finding(FindingType::InvalidValue, $field, ['layer' => 'config', 'field' => $field, 'expected' => $expected]);
            }

            // A name under keys that is none of the three would otherwise do nothing in silence.
            $settings = config('fin-protector.keys');

            foreach (is_array($settings) ? array_diff(array_keys($settings), ['format', 'case', 'ability_case']) : [] as $unknown) {
                $findings[] = new Finding(FindingType::UnknownArgument, 'keys', ['layer' => 'config', 'argument' => $unknown]);
            }
        }

        // The same for the map of ability labels and the package's own label resolver.
        if ($labels instanceof LabelResolver) {
            foreach ($labels->problems() as [$field, $expected]) {
                $findings[] = new Finding(FindingType::InvalidValue, $field, ['layer' => 'config', 'field' => $field, 'expected' => $expected]);
            }
        }

        // The editor's two settings, read as the screen reads them.
        $editor = $this->container->make(EditorSettings::class);

        foreach ($editor->problems() as [$field, $expected]) {
            $findings[] = new Finding(FindingType::InvalidValue, $field, ['layer' => 'config', 'field' => $field, 'expected' => $expected]);
        }

        foreach ($editor->unknown() as $unknown) {
            $findings[] = new Finding(FindingType::UnknownArgument, 'editor', ['layer' => 'config', 'argument' => $unknown]);
        }

        // The role whose holders pass every check, read as the Gate's callback reads it.
        foreach (SuperAdmin::problems() as [$field, $expected]) {
            $findings[] = new Finding(FindingType::InvalidValue, $field, ['layer' => 'config', 'field' => $field, 'expected' => $expected]);
        }

        foreach (SuperAdmin::unknown() as $unknown) {
            $findings[] = new Finding(FindingType::UnknownArgument, 'super_admin', ['layer' => 'config', 'argument' => $unknown]);
        }

        // The panels block and the plugins' accessPermission(), read as the user model's trait reads them.
        $access = $this->container->make(PanelAccess::class);
        $findings = [...$findings, ...$access->problems()];

        // The word over each of Filament's columns, asked once. A throw costs that word, and the package's own is used.
        $heads = [];

        foreach (array_keys(LabelResolver::ABILITIES) as $ability) {
            $heads[$ability] = $this->attempt(fn (): string => $labels->standardAbilityLabel($ability), null, 'standardAbilityLabel', $findings, $labels::class)
                ?? $this->container->make(LabelResolver::class)->standardAbilityLabel($ability);
        }

        try {
            $result = $discovery->discover();
        } catch (Throwable $exception) {
            $findings[] = new Finding(FindingType::ResolverFailed, 'resolvers.discovery', ['class' => $discovery::class, 'message' => $exception->getMessage()]);
            $result = $discovery instanceof PanelDiscovery ? new DiscoveryResult([], [], []) : $this->container->make(PanelDiscovery::class)->discover();
        }

        $findings = [...$findings, ...$result->findings];
        $panels = Filament::getPanels();

        /** @var array<int, Entity> $cleaned every entry as the rest of the build reads it */
        $cleaned = [];

        foreach ($result->entities as $index => $entity) {
            if (! isset($panels[$entity->panel])) {
                $findings[] = new Finding(FindingType::ResolverFailed, $entity->class, ['message' => 'Panel ['.$entity->panel.'] is not registered'], $entity->panel);

                continue;
            }

            /** @var list<mixed> $handed a discovery class can hand over anything, whatever the entry's own types say */
            $handed = $entity->abilities;

            // What is neither text nor a number is no ability and has no name to record. It is left out of the entry, so nothing that reads the entry meets it.
            foreach ($handed as $place => $ability) {
                if (! is_string($ability) && ! is_int($ability)) {
                    $findings[] = new Finding(FindingType::InvalidValue, $entity->class, ['layer' => 'discovery', 'field' => 'abilities', 'expected' => 'string', 'given' => get_debug_type($ability)], $entity->panel);
                    unset($handed[$place]);
                }
            }

            if (count($handed) !== count($entity->abilities)) {
                $entity = $entity->with(abilities: array_values($handed));
            }

            /** @var array<array-key, mixed> $exact the same holds for the exact keys */
            $exact = $entity->keys;

            // An exact key that is neither text nor a number is no key. It is recorded and left out, so that ability's key is built as if none was given.
            foreach ($exact as $ability => $key) {
                if (! is_string($key) && ! is_int($key)) {
                    if ($key !== null) {
                        $findings[] = new Finding(FindingType::InvalidValue, $entity->class, ['layer' => 'discovery', 'field' => 'keys', 'expected' => 'string', 'given' => get_debug_type($key), 'ability' => (string) $ability], $entity->panel);
                    }

                    unset($exact[$ability]);
                }
            }

            if (count($exact) !== count($entity->keys)) {
                $entity = $entity->with(keys: $exact);
            }

            $cleaned[$index] = $entity;
        }

        /** @var array<string, array{0: Entity, 1: array<string, string>, 2: string, 3: ?string, 4: ?string, 5: array<string, string>, 6: array<string, array{reason: string, label: string, key: string|null}>}> $described */
        $described = [];

        foreach ($cleaned as $index => $entity) {
            // A widget that only a resource or a page shows sits in the group of that one, unless a group was declared for it.
            $groupOf = $entity;

            if ($entity->type === EntityType::Widget && ! $entity->registeredPlainly && $entity->group === null) {
                // A page with no permission has no entry, and still has its group.
                if ($entity->resources === [] && $entity->pages !== []) {
                    $groupOf = $entity->with(type: EntityType::Page, class: $entity->pages[0]);
                }

                foreach ($cleaned as $other) {
                    if ($other->panel === $entity->panel && $other->class === ($entity->resources[0] ?? $entity->pages[0] ?? null)) {
                        $groupOf = $other;
                    }
                }
            }

            $described[$index] = $this->context->within($panels[$entity->panel], function () use ($entity, $groupOf, $builder, $groups, $labels, &$findings): array {
                $keys = [];
                $abilityLabels = [];
                $refused = [];

                foreach ($entity->abilities as $ability) {
                    // A discovery class can hand over any name. One made only of digits is no ability: as an array's key PHP makes a number of it.
                    if (Text::isNumber($ability)) {
                        $findings[] = new Finding(FindingType::InvalidValue, $entity->class, ['layer' => 'discovery', 'field' => 'abilities', 'expected' => 'an ability that is not made only of digits', 'ability' => (string) $ability], $entity->panel);

                        continue;
                    }

                    // A class by itself gets its key by the same steps, so a check on a request asks for this one.
                    $key = $this->attempt(fn () => KeyResolver::build($entity, $ability, $builder), $entity, 'key', $findings);

                    $abilityLabel = function () use ($entity, $ability, $labels, &$findings): string {
                        return $this->attempt(fn () => $labels->abilityLabel($entity, $ability), $entity, 'abilityLabel', $findings) ?? Text::headline($ability);
                    };

                    // Why the key cannot be a permission name, if it cannot. An answer that is no text is no key, like an empty one.
                    $refusal = is_string($key) ? KeyRules::refusal($key) : 'empty';

                    // An ability with no usable key cannot be offered. A throw was recorded already. An empty answer is recorded here and kept with its label, so its row can say which box is missing and why.
                    if (! is_string($key) || $refusal === 'empty') {
                        if ($key !== null) {
                            $findings[] = new Finding(FindingType::UnsafeKey, $entity->class, ['reason' => 'empty', 'ability' => $ability], $entity->panel);
                            $refused[$ability] = ['reason' => 'empty', 'label' => $abilityLabel(), 'key' => null];
                        }

                        continue;
                    }

                    // A key made only of digits is never a permission, wherever it came from: spatie reads a number as an id. It is kept the same way.
                    if ($refusal === 'digits') {
                        $findings[] = new Finding(FindingType::UnsafeKey, $entity->class, ['reason' => 'digits', 'ability' => $ability, 'key' => $key], $entity->panel);
                        $refused[$ability] = ['reason' => 'digits', 'label' => $abilityLabel(), 'key' => $key];

                        continue;
                    }

                    $keys[$ability] = $key;
                    $abilityLabels[$ability] = $abilityLabel();
                }

                return [
                    $entity,
                    $keys,
                    $this->attempt(fn () => $labels->label($entity), $entity, 'label', $findings) ?? Text::headline(class_basename($entity->class)),
                    $this->attempt(fn () => $groups->group($groupOf), $entity, 'group', $findings),
                    $this->attempt(fn () => $labels->description($entity), $entity, 'description', $findings),
                    $abilityLabels,
                    $refused,
                ];
            });
        }

        // Who claims each key. Two resources on one model claim it as one owner, and so does one class on two panels.
        $owners = [];

        foreach ($described as [$entity, $keys]) {
            foreach ($keys as $key) {
                $owners[$key][$entity->model ?? $entity->class] = true;
            }
        }

        // The package's own discovery lets no key made only of digits through. A host's can.
        $customPermissions = [];

        foreach ($result->customPermissions as $key => $custom) {
            $sources = $custom->plugins === [] ? ['config'] : array_map(fn (string $plugin): string => 'plugin:'.$plugin, $custom->plugins);

            if (Text::isNumber($key)) {
                $findings[] = new Finding(FindingType::InvalidValue, (string) $key, ['layer' => 'discovery', 'field' => 'custom', 'expected' => 'a key that is not made only of digits', 'sources' => $sources]);

                continue;
            }

            $customPermissions[$key] = $custom;

            foreach ($sources as $owner) {
                $owners[$key][$owner] = true;
            }
        }

        // The access permission of each panel that is read and asks for one. A key a custom entry names too is that permission, and the entry keeps its texts. Panels pinned to one key share it and are one owner.
        /** @var array<string, list<string>> $accessOf key => the panels it opens and has a box on */
        $accessOf = [];
        /** @var array<string, list<string>> $builtFor key => the panels whose key was built and came out as this one */
        $builtFor = [];
        $leftOut = KeyResolver::listOf('exclude_panels');

        foreach ($panels as $id => $panel) {
            $key = $access->key($panel);

            if ($key === null) {
                continue;
            }

            // A panel under exclude_panels has no box and is still asked for its key, so the key it builds counts here like any other panel's.
            if ($access->of($panel)['source'] === 'built') {
                $builtFor[$key][] = (string) $id;
            }

            if (! in_array((string) $id, $leftOut, true)) {
                $accessOf[$key][] = (string) $id;
            }
        }

        foreach ($builtFor + $accessOf as $key => $ignored) {
            $built = $builtFor[$key] ?? [];
            $opens = $accessOf[$key] ?? [];

            // Two panels whose ids build the same key did not choose to share it: each is an owner, and the key is a collision.
            if (count($built) > 1) {
                foreach ($built as $id) {
                    $owners[$key]['panel:'.$id] = true;
                }
            } elseif ($opens !== [] && ! isset($customPermissions[$key])) {
                $owners[$key]['panel:'.(array_values(array_intersect($built, $opens))[0] ?? $opens[0])] = true;
            }
        }

        $owners = array_map(array_keys(...), $owners);
        [$collisions, $others, $named] = $this->detectCollisions($owners, $described);

        foreach ($owners as $key => $sources) {
            $key = (string) $key;

            // One finding per character the key holds, then one for a key that is too long. An empty key and one of digits were dealt with where they came from.
            foreach (KeyRules::refusals($key) as [$reason, $detail]) {
                if ($reason === 'character') {
                    $findings[] = new Finding(FindingType::UnsafeKey, $key, ['reason' => 'character', 'character' => $detail, 'sources' => $sources]);
                }

                if ($reason === 'length') {
                    $findings[] = new Finding(FindingType::UnsafeKey, $key, ['reason' => 'length', 'limit' => $detail, 'sources' => $sources]);
                }
            }
        }

        $access = $this->container->make(AccessInspector::class);
        $entities = [];
        $permissions = [];
        $flagged = [];

        foreach ($described as [$entity, $keys, $label, $group, $description, $abilityLabels, $refused]) {
            $policy = $entity->type === EntityType::Resource && $this->inspectsPolicies
                ? $this->attempt(fn () => $this->policies->inspect($entity->model, $keys), $entity, 'policy', $findings)
                : null;

            // The same for a page or a widget, by the method Filament asks. One that cannot be read costs its report and is recorded.
            $report = $entity->type !== EntityType::Resource && $this->inspectsPolicies
                ? $this->attempt(fn () => $access->inspect($entity->class, $keys['view'] ?? null), $entity, $entity->type === EntityType::Widget ? 'canView' : 'canAccess', $findings)
                : null;

            $owner = $entity->model ?? $entity->class;
            $entityCollisions = [];
            $entityNamed = [];

            foreach ($keys as $ability => $key) {
                $claimants = $others[$key] ?? [];
                $collidesWith = array_values(array_diff($claimants, [$owner]));

                // Two of one owner's keys that differ only by case: nobody else claims them, and they are still one row where the database compares without case. The owner is then named as its own other side, so the row and both permissions are flagged.
                if ($claimants !== [] && $collidesWith === []) {
                    $collidesWith = [$owner];
                }

                if ($collidesWith !== []) {
                    $entityCollisions[$ability] = $collidesWith;
                }

                // A key that is an ability's name has two sides, and both are flagged. The row whose key it is...
                $sides = isset($named[$key]) ? [$key => $named[$key]] : [];

                // ...and the row of every model that offers that ability, at that ability, with its own permission.
                if (isset($named[$ability]) && in_array($entity->model, $named[$ability]->models, true)) {
                    $sides[$ability] = $named[$ability];
                }

                if ($sides !== []) {
                    $entityNamed[$ability] = array_values($sides);
                }

                $flagged[$key] = ($flagged[$key] ?? []) + $sides;
                $existing = $permissions[$key] ?? null;

                $permissions[$key] = new Permission(
                    key: $key,
                    ability: $existing->ability ?? $ability,
                    label: $existing->label ?? $abilityLabels[$ability],
                    entityLabel: $existing->entityLabel ?? $label,
                    group: $existing !== null ? $existing->group : $group,
                    description: $existing !== null ? $existing->description : $description,
                    model: $existing !== null ? $existing->model : $entity->model,
                    panels: array_values(array_unique([...($existing->panels ?? []), $entity->panel])),
                    sources: array_values(array_unique([...($existing->sources ?? []), $entity->class])),
                    policyState: $existing !== null ? $existing->policyState : $policy?->state,
                    collidesWith: array_values(array_unique([...($existing->collidesWith ?? []), ...$collidesWith])),
                    abilityNameCollisions: array_values($flagged[$key]),
                );
            }

            $entities[] = new EntityEntry($entity, $label, $group, $description, $keys, $abilityLabels, $policy, $entityCollisions, $entityNamed, $refused, $report);
        }

        foreach ($customPermissions as $key => $custom) {
            $sources = $custom->plugins === [] ? ['config'] : array_map(fn (string $plugin): string => 'plugin:'.$plugin, $custom->plugins);
            $existing = $permissions[$key] ?? null;

            // A custom key an entry also built is one permission. The entry's text stays, and both are flagged.
            $permissions[$key] = new Permission(
                key: $key,
                ability: $existing?->ability,
                label: $existing->label ?? $this->attempt(fn () => $labels->customLabel($custom), null, 'customLabel', $findings, $key) ?? Text::headline($key),
                entityLabel: $existing?->entityLabel,
                group: $existing !== null ? $existing->group : ($custom->group === null ? null : Text::translate($custom->group)),
                description: $existing !== null ? $existing->description : ($custom->description === null ? null : Text::translate($custom->description)),
                model: $existing?->model,
                panels: array_values(array_unique([...($existing->panels ?? []), ...$custom->panels])),
                sources: array_values(array_unique([...($existing->sources ?? []), ...$sources])),
                policyState: $existing?->policyState,
                collidesWith: array_values(array_unique($others[$key] ?? [])),
                abilityNameCollisions: array_values(($flagged[$key] ?? []) + (isset($named[$key]) ? [$key => $named[$key]] : [])),
            );
        }

        foreach ($accessOf as $key => $opens) {
            $key = (string) $key;
            $existing = $permissions[$key] ?? null;
            $sources = array_map(static fn (string $id): string => 'panel:'.$id, $opens);

            $permissions[$key] = new Permission(
                key: $key,
                ability: $existing?->ability,
                label: $existing->label ?? __('fin-protector::editor.access.label'),
                entityLabel: $existing?->entityLabel,
                group: $existing?->group,
                description: $existing?->description,
                model: $existing?->model,
                // Where something else declares the key too, its panels stay as that declared them: a key from the config alone is still offered on every guard.
                panels: $existing !== null ? $existing->panels : $opens,
                sources: array_values(array_unique([...($existing->sources ?? []), ...$sources])),
                policyState: $existing?->policyState,
                collidesWith: $existing !== null ? $existing->collidesWith : array_values(array_unique($others[$key] ?? [])),
                abilityNameCollisions: $existing !== null ? $existing->abilityNameCollisions : array_values(isset($named[$key]) ? [$key => $named[$key]] : []),
                accessOf: $opens,
            );
        }

        return ['entities' => $entities, 'permissions' => $permissions, 'findings' => $findings, 'collisions' => $collisions, 'heads' => $heads];
    }

    /**
     * The three ways a permission is claimed twice. Nothing is dropped:
     * every source keeps its key, and each is told who else claims it.
     *
     * @param  array<string, list<string>>  $owners  key => who claims it
     * @param  array<int, array{0: Entity, 1: array<string, string>}>  $described
     *
     * @return array{0: list<Collision>, 1: array<string, list<string>>, 2: array<string, Collision>} the collisions; per key every source that claims that one permission; and per key that is an ability's name its collision
     */
    private function detectCollisions(array $owners, array $described): array
    {
        $collisions = [];
        $others = [];
        $named = [];

        // Two different sources with one key.
        foreach ($owners as $key => $sources) {
            if (count($sources) > 1) {
                $collisions[] = new Collision(CollisionType::SameKey, [(string) $key], $sources);
                $others[$key] = $sources;
            }
        }

        // Keys that differ only by case: one row on a database that compares without case.
        $spellings = [];

        foreach (array_keys($owners) as $key) {
            $spellings[mb_strtolower((string) $key)][] = (string) $key;
        }

        foreach ($spellings as $keys) {
            if (count($keys) < 2) {
                continue;
            }

            $sources = array_values(array_unique(array_merge(...array_map(fn (string $key): array => $owners[$key], $keys))));
            $collisions[] = new Collision(CollisionType::CaseOnly, $keys, $sources);

            foreach ($keys as $key) {
                $others[$key] = array_values(array_unique([...($others[$key] ?? []), ...$sources]));
            }
        }

        // A key that is also an ability's name. The permission answers that ability's check on every model that has it.
        $offering = array_fill_keys(array_keys(LabelResolver::ABILITIES), []);

        foreach ($described as [$entity, $keys]) {
            foreach (array_keys($keys) as $ability) {
                // The check it answers is a policy's, so beyond the twelve only a resource with a model offers a name, and the models are listed. A page or a widget has none.
                if ($entity->type === EntityType::Resource && $entity->model !== null) {
                    $offering[$ability][] = $entity->model;
                }
            }
        }

        foreach ($owners as $key => $sources) {
            if (! isset($offering[$key])) {
                continue;
            }

            // Who claims the key and whose check it answers are kept apart: a notice needs both to say why it matters.
            // The key and a model's own key are two permissions, so nothing is added to $others, which links the claims on one.
            $models = array_values(array_unique($offering[$key]));
            $collisions[] = $named[$key] = new Collision(CollisionType::AbilityName, [(string) $key], $sources, $models);
        }

        return [$collisions, $others, $named];
    }

    /**
     * One question to a resolver. A throw costs that one answer and is
     * recorded.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @param  list<Finding>  $findings
     *
     * @return TReturn|null
     */
    private function attempt(callable $callback, ?Entity $entity, string $question, array &$findings, ?string $subject = null): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            $findings[] = new Finding(FindingType::ClassFailed, $entity->class ?? (string) $subject, ['method' => $question, 'message' => $exception->getMessage()], $entity?->panel);

            return null;
        }
    }
}

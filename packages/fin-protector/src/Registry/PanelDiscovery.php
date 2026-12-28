<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use Closure;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Widgets\WidgetConfiguration;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Editor\EditorSettings;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Database\Eloquent\SoftDeletes;
use ReflectionMethod;
use Throwable;
use TypeError;

/**
 * Walks every panel and returns what has permissions: each class with the
 * abilities it ends up with after convention, the class and the config, and
 * the custom permissions of the plugins and the host. Builds on every call
 * and keeps nothing between calls.
 */
final class PanelDiscovery implements DiscoversPermissions
{
    private const SOFT_DELETE_ABILITIES = ['restore', 'restoreAny', 'forceDelete', 'forceDeleteAny'];

    /** @var list<Entity> */
    private array $entities = [];

    /** @var array<string, CustomPermission> */
    private array $custom = [];

    /** @var list<Finding> */
    private array $findings = [];

    /** @var array<string, true> every class name and key the config could have matched */
    private array $seen = [];

    /** @var list<string> the base every resource starts from */
    private array $defaultAbilities = [];

    /** @var list<string> the class names and keys the config leaves out */
    private array $excluded = [];

    /** @var list<string> the ids of the panels the config leaves out as a whole */
    private array $skippedPanels = [];

    /** @var array<string, mixed> the config's entry for a class, by class name */
    private array $overrides = [];

    public function __construct(
        private readonly DeclarationReader $reader,
        private readonly AbilityResolver $resolver,
        private readonly PanelContext $context,
        private readonly PackageLocator $packages,
    ) {}

    public function discover(): DiscoveryResult
    {
        $this->entities = $this->custom = $this->findings = $this->seen = [];
        $this->readConfig();

        foreach (Filament::getPanels() as $panel) {
            if (in_array($panel->getId(), $this->skippedPanels, true)) {
                continue;
            }

            $this->context->within($panel, fn () => $this->readPanel($panel));
        }

        $this->readConfiguredCustomPermissions();
        $this->reportUnmatchedConfigEntries();

        return new DiscoveryResult($this->entities, $this->custom, $this->findings);
    }

    /**
     * One class as discover() reads it, from the class and the config alone.
     * No panel is asked what it has, so this says nothing of whether the
     * class is listed, or of how it is registered: registeredPlainly is
     * always true here, and configurationKeys, resources and pages are empty.
     * What is wrong with the declaration is not told either.
     *
     * @param  class-string  $class
     */
    public function entity(EntityType $type, string $class, string $panel): Entity
    {
        $this->readConfig();

        // What this read gave is handed back, and never the first of a list. A declaration can ask for another class's key, which reads that class in between, and this one would then get the other's key.
        return $this->read($type, $class, $panel, ['plain' => true, 'keys' => []]);
    }

    /**
     * The resources of a panel, one entry per class, from its plain list and
     * its configurations: whether the class is on it by its name, and the
     * keys it is configured under, in their order.
     *
     * @return array<array-key, array{plain: bool, keys: list<string>}> by class; PHP makes an integer of a name made only of digits
     */
    public static function resourcesOf(Panel $panel): array
    {
        $resources = [];

        foreach ($panel->getResources() as $class) {
            $resources[$class] = ['plain' => true, 'keys' => []];
        }

        foreach ($panel->getResourceConfigurations() as $configuration) {
            $resources[$configuration->getResource()] ??= ['plain' => false, 'keys' => []];
            $resources[$configuration->getResource()]['keys'][] = $configuration->getKey();
        }

        return $resources;
    }

    private function readPanel(Panel $panel): void
    {
        $id = $panel->getId();
        $resourcePages = [];
        $resourceWidgets = [];
        $pageWidgets = [];

        foreach (self::resourcesOf($panel) as $class => $registration) {
            // PHP makes an integer of a name made only of digits when it is an array's key.
            $class = (string) $class;

            if ($this->isExcluded($class)) {
                $this->seeClassesOf($class);

                continue;
            }

            if (! $this->loads($class, $id)) {
                continue;
            }

            $this->guard($class, $id, null, fn () => $this->addEntity(EntityType::Resource, $class, $id, $registration));

            $this->guard($class, $id, 'getPages', function () use ($class, &$resourcePages): void {
                foreach ($class::getPages() as $pageRegistration) {
                    $resourcePages[$pageRegistration->getPage()] = $class;
                }
            });

            $this->guard($class, $id, 'getWidgets', function () use ($class, $id, &$resourceWidgets): void {
                foreach ($this->named($class::getWidgets(), $class, $id, 'getWidgets') as $widget) {
                    $resourceWidgets[] = [$widget, $class];
                }
            });
        }

        // Pages: the same split. A resource's own page never gets a row.
        $pages = [];

        foreach ($panel->getPages() as $class) {
            $pages[$class] = ['plain' => true, 'keys' => []];
        }

        foreach ($panel->getPageConfigurations() as $configuration) {
            $pages[$configuration->getPage()] ??= ['plain' => false, 'keys' => []];
            $pages[$configuration->getPage()]['keys'][] = $configuration->getKey();
        }

        foreach (array_keys($resourcePages) as $class) {
            $pages[$class] ??= ['plain' => false, 'keys' => []];
        }

        foreach ($pages as $class => $registration) {
            // PHP makes an integer of a name made only of digits when it is an array's key.
            $class = (string) $class;

            if ($this->isExcluded($class)) {
                $this->seeWidgetsOf($class);

                continue;
            }

            if (! $this->loads($class, $id)) {
                continue;
            }

            // What stands on a resource's page is the resource's, as if it named the widget itself.
            foreach (self::widgetsOf($class) as $method => $widgets) {
                $this->guard($class, $id, $method, function () use ($class, $id, $method, $widgets, $resourcePages, &$resourceWidgets, &$pageWidgets): void {
                    foreach ($this->named($widgets(), $class, $id, $method) as $widget) {
                        if (isset($resourcePages[$class])) {
                            $resourceWidgets[] = [$widget, $resourcePages[$class]];
                        } else {
                            $pageWidgets[] = [$widget, $class];
                        }
                    }
                });
            }

            $this->guard($class, $id, null, function () use ($class, $id, $registration, $resourcePages): void {
                if (isset($resourcePages[$class]) || is_subclass_of($class, ResourcePage::class)) {
                    // The trait there declares nothing. It closes the page, which has no box of its own.
                    if ($this->declares($class)) {
                        $this->seen[$class] = true;
                        $this->findings[] = new Finding(FindingType::MisplacedDeclaration, $class, ['resource' => $resourcePages[$class] ?? null], $id);
                    }

                    return;
                }

                if ($this->asks($class)) {
                    $this->addEntity(EntityType::Page, $class, $id, $registration);
                }
            });
        }

        // Widgets: the panel's list, unwrapped, each resource's and each page's. Filament sorts the panel's list by asking every widget on it, so one that fails costs the whole list and nothing else.
        $widgets = [];

        $this->guard($id, $id, 'getWidgets', function () use ($panel, &$widgets): void {
            foreach ($panel->getWidgets() as $widget) {
                $widgets[$widget instanceof WidgetConfiguration ? $widget->widget : $widget] = ['plain' => true, 'keys' => [], 'resources' => [], 'pages' => []];
            }
        });

        foreach (['resources' => $resourceWidgets, 'pages' => $pageWidgets] as $shownBy => $found) {
            foreach ($found as [$class, $place]) {
                $widgets[$class] ??= ['plain' => false, 'keys' => [], 'resources' => [], 'pages' => []];

                // A page of the resource can show what the resource names too, and a page one widget twice.
                if (! in_array($place, $widgets[$class][$shownBy], true)) {
                    $widgets[$class][$shownBy][] = $place;
                }
            }
        }

        foreach ($widgets as $class => $registration) {
            // PHP makes an integer of a name made only of digits when it is an array's key.
            $class = (string) $class;

            if ($this->isExcluded($class) || ! $this->loads($class, $id)) {
                continue;
            }

            $this->guard($class, $id, null, function () use ($class, $id, $registration): void {
                if ($this->asks($class)) {
                    $this->addEntity(EntityType::Widget, $class, $id, $registration);
                }
            });
        }

        // Each plugin is read with its panel current, whatever the one before it left behind.
        foreach ($panel->getPlugins() as $pluginId => $plugin) {
            $this->context->within($panel, fn () => $this->readPlugin((string) $pluginId, $plugin, $id));

            if ($plugin instanceof FinProtectorPlugin) {
                $this->reportRoleResource($plugin, (string) $pluginId, $id);
                $this->reportEditorLayout($plugin, (string) $pluginId, $id);
            }
        }
    }

    /**
     * What a page says of its widgets, as a question for each method Filament
     * reads them from: above its content, below it, and on a dashboard the
     * list between. Only a method the page or a parent of the app's writes is
     * among them: Filament's own name nothing, or what the panel lists.
     *
     * The page is made as Livewire makes every component, with new, and only
     * for an answer. It is not mounted, so it has no record and no filter.
     *
     * @return array<string, Closure(): array<mixed>> by method
     */
    public static function widgetsOf(string $page): array
    {
        $questions = [];

        foreach (['getHeaderWidgets', 'getFooterWidgets', ...(is_subclass_of($page, Dashboard::class) ? ['getWidgets'] : [])] as $name) {
            $method = method_exists($page, $name) ? new ReflectionMethod($page, $name) : null;

            if ($method !== null && ! str_starts_with($method->getDeclaringClass()->getName(), 'Filament\\')) {
                $questions[$name] = static fn (): array => $method->invoke(new $page);
            }
        }

        return $questions;
    }

    /**
     * The widgets of a list by name. A class's own method can hand back
     * anything, and what is no name costs that one entry.
     *
     * @param  array<mixed>  $widgets
     *
     * @return list<string>
     */
    private function named(array $widgets, string $class, string $panel, string $method): array
    {
        $named = [];

        foreach ($widgets as $widget) {
            $widget = $widget instanceof WidgetConfiguration ? $widget->widget : $widget;

            if (! is_string($widget)) {
                $this->findings[] = new Finding(FindingType::ClassFailed, $class, ['method' => $method, 'message' => 'A widget is listed as '.get_debug_type($widget).', not by its class name'], $panel);

                continue;
            }

            $named[] = $widget;
        }

        return $named;
    }

    /**
     * A class handed to the plugin's roleResource() that does not extend the
     * package's role resource is not used. That is a mistake in the host's
     * panel provider, so it is reported and never thrown.
     */
    private function reportRoleResource(FinProtectorPlugin $plugin, string $pluginId, string $panel): void
    {
        $named = $plugin->getRoleResource();

        if ($named !== null && ! is_a($named, RoleResource::class, true)) {
            $this->findings[] = new Finding(FindingType::InvalidValue, $named, ['layer' => 'plugin', 'plugin' => $pluginId, 'field' => 'roleResource', 'expected' => 'a class that extends '.RoleResource::class], $panel);
        }
    }

    /**
     * A value handed to the plugin's editorLayout() that names no layout
     * leaves the layout to the config. That is a mistake in the host's
     * panel provider too, so it is reported. A closure is not asked.
     */
    private function reportEditorLayout(FinProtectorPlugin $plugin, string $pluginId, string $panel): void
    {
        $unknown = $plugin->getUnknownEditorLayout();

        if ($unknown !== null) {
            $this->findings[] = new Finding(FindingType::InvalidValue, $unknown, ['layer' => 'plugin', 'plugin' => $pluginId, 'field' => 'editorLayout', 'expected' => EditorSettings::LAYOUT_EXPECTED], $panel);
        }
    }

    /**
     * A name a panel lists that is not a class that loads is recorded once
     * and asked nothing.
     */
    private function loads(string $class, string $panel): bool
    {
        try {
            $loads = class_exists($class);
            $message = 'Class "'.$class.'" not found';
        } catch (Throwable $exception) {
            $loads = false;
            $message = $exception->getMessage();
        }

        if (! $loads) {
            $this->seen[$class] = true;
            $this->findings[] = new Finding(FindingType::ClassFailed, $class, ['method' => null, 'message' => $message], $panel);
        }

        return $loads;
    }

    /**
     * One class that throws costs what was being asked of it and nothing
     * else. $method names the call when it is one of the class's own.
     */
    private function guard(string $class, string $panel, ?string $method, callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            $this->findings[] = new Finding(FindingType::ClassFailed, $class, ['method' => $method, 'message' => $exception->getMessage()], $panel);
        }
    }

    /**
     * A page or widget is listed only when it asks: with the trait that
     * closes it, its own or a parent's, or with a declaration.
     */
    private function asks(string $class): bool
    {
        return in_array(RequiresPermission::class, class_uses_recursive($class), true) || $this->declares($class);
    }

    /**
     * A declaration stands on the class, or under overrides, where the host
     * names it.
     */
    private function declares(string $class): bool
    {
        return $this->reader->fromClass($class)[0]->declared || array_key_exists($class, $this->overrides);
    }

    /**
     * @param  class-string  $class
     * @param  array{plain: bool, keys: list<string>, resources?: list<class-string>, pages?: list<class-string>}  $registration
     */
    private function addEntity(EntityType $type, string $class, string $panel, array $registration): void
    {
        $this->entities[] = $this->read($type, $class, $panel, $registration);
    }

    /**
     * One class with everything that decides its keys: what it declares,
     * then what the config says of it.
     *
     * @param  class-string  $class
     * @param  array{plain: bool, keys: list<string>, resources?: list<class-string>, pages?: list<class-string>}  $registration
     */
    private function read(EntityType $type, string $class, string $panel, array $registration): Entity
    {
        $this->seen[$class] = true;

        [$declared, $findings] = $this->reader->fromClass($class);
        $layers = ['class' => $declared];
        $namedInConfig = array_key_exists($class, $this->overrides);

        if ($namedInConfig) {
            [$override, $overrideFindings] = $this->reader->fromOverride($class, $this->overrides[$class]);
            $layers['config'] = $override;
            $findings = [...$findings, ...$overrideFindings];
        }

        $model = null;
        $usesSoftDeletes = false;
        $base = ['view'];

        if ($type === EntityType::Resource) {
            $base = $this->defaultAbilities;

            try {
                $candidate = $class::getModel();
            } catch (Throwable $exception) {
                $candidate = null;
                $findings[] = new Finding(FindingType::ClassFailed, $class, ['method' => 'getModel', 'message' => $exception->getMessage()]);
            }

            // Asking a class that does not exist for its traits would warn, so the check comes first.
            if (is_string($candidate) && class_exists($candidate)) {
                $model = $candidate;
                $usesSoftDeletes = in_array(SoftDeletes::class, class_uses_recursive($candidate), true);
            } elseif ($candidate !== null) {
                $findings[] = new Finding(FindingType::ModelNotFound, $class, ['model' => $candidate]);
            }

            if ($usesSoftDeletes) {
                $base = [...$base, ...self::SOFT_DELETE_ABILITIES];
            }
        }

        $resolved = $this->resolver->resolve($type, $class, $base, $layers);

        foreach ([...$findings, ...$resolved['findings']] as $finding) {
            $this->findings[] = $finding->onPanel($panel);
        }

        // Text fields: the config's value replaces the class's.
        $text = fn (string $field): ?string => (isset($layers['config']) ? $layers['config']->{$field} : null) ?? $declared->{$field};

        return new Entity(
            type: $type,
            class: $class,
            panel: $panel,
            abilities: $resolved['abilities'],
            abilityLabels: $resolved['labels'],
            model: $model,
            usesSoftDeletes: $usesSoftDeletes,
            configurationKeys: $registration['keys'],
            registeredPlainly: $registration['plain'],
            declaredOnClass: $declared->declared,
            namedInConfig: $namedInConfig,
            group: $text('group'),
            label: $text('label'),
            description: $text('description'),
            key: $text('key'),
            keys: $resolved['keys'],
            package: $this->packages->packageOf($class),
            resources: $registration['resources'] ?? [],
            pages: $registration['pages'] ?? [],
        );
    }

    /**
     * The custom permissions one plugin offers on one panel, from an instance
     * method found by name. A plugin that throws or returns something else
     * is skipped and recorded. The key is kept exactly as the plugin wrote
     * it.
     */
    private function readPlugin(string $pluginId, object $plugin, string $panel): void
    {
        if (! method_exists($plugin, 'getCustomPermissions')) {
            return;
        }

        $method = new ReflectionMethod($plugin, 'getCustomPermissions');

        if (! $method->isPublic() || $method->getNumberOfRequiredParameters() > 0) {
            $this->findings[] = new Finding(FindingType::PluginFailed, $pluginId, ['reason' => 'not callable'], $panel);

            return;
        }

        try {
            $permissions = $plugin->getCustomPermissions();
        } catch (TypeError $exception) {
            // Under an array return type PHP refuses the wrong value itself. That is still a wrong return, not a failure inside the method.
            $wrongReturn = str_contains($exception->getMessage(), '::getCustomPermissions(): Return value must be of type');
            $this->findings[] = new Finding(FindingType::PluginFailed, $pluginId, $wrongReturn ? ['reason' => 'did not return an array'] : ['reason' => 'threw', 'message' => $exception->getMessage()], $panel);

            return;
        } catch (Throwable $exception) {
            $this->findings[] = new Finding(FindingType::PluginFailed, $pluginId, ['reason' => 'threw', 'message' => $exception->getMessage()], $panel);

            return;
        }

        if (! is_array($permissions)) {
            $this->findings[] = new Finding(FindingType::PluginFailed, $pluginId, ['reason' => 'did not return an array'], $panel);

            return;
        }

        foreach ($permissions as $key => $fields) {
            // PHP turns a key made only of digits into an integer, so it cannot be told from a list that was never keyed. Neither is a permission.
            if (is_array($fields) && Text::isNumber($key)) {
                $this->findings[] = new Finding(FindingType::PluginFailed, $pluginId, ['reason' => 'key is made only of digits', 'entry' => (string) $key], $panel);

                continue;
            }

            if (! is_string($key) || trim($key) === '' || ! is_array($fields)) {
                // The entry is named by text only, so a finding never carries an object.
                $entry = is_string($key) ? $key : (is_string($fields) ? $fields : get_debug_type($fields));
                $this->findings[] = new Finding(FindingType::PluginFailed, $pluginId, ['reason' => 'entry is not key => fields', 'entry' => $entry], $panel);

                continue;
            }

            if ($this->isExcluded($key)) {
                continue;
            }

            $texts = $this->texts($key, $fields, ['layer' => 'plugin', 'plugin' => $pluginId], $panel);

            // Offered before, by this plugin on another panel or by another plugin: each field keeps the first text given for it, and the panels add up.
            $existing = $this->custom[$key] ?? null;

            $this->custom[$key] = new CustomPermission(
                key: $key,
                label: $existing->label ?? $texts['label'],
                group: $existing->group ?? $texts['group'],
                description: $existing->description ?? $texts['description'],
                panels: array_values(array_unique([...($existing->panels ?? []), $panel])),
                plugin: $existing->plugin ?? $pluginId,
                plugins: array_values(array_unique([...($existing->plugins ?? []), $pluginId])),
            );
        }
    }

    /**
     * The host's own keys, and the host's text over a plugin's for a key
     * both name. Runs after every panel was read.
     */
    private function readConfiguredCustomPermissions(): void
    {
        foreach ($this->configured('custom') as $key => $fields) {
            // The same as for a plugin: a key made only of digits, or a list that was never keyed, is no permission.
            if (is_array($fields) && Text::isNumber($key)) {
                $this->findings[] = new Finding(FindingType::InvalidValue, (string) $key, ['layer' => 'config', 'field' => 'custom', 'expected' => 'a key that is not made only of digits']);

                continue;
            }

            if (! is_string($key) || trim($key) === '' || ! is_array($fields)) {
                $subject = is_string($key) ? $key : (is_string($fields) ? $fields : (string) $key);
                $this->findings[] = new Finding(FindingType::InvalidValue, $subject, ['layer' => 'config', 'field' => 'custom', 'expected' => 'key => fields']);

                continue;
            }

            if ($this->isExcluded($key)) {
                continue;
            }

            $texts = $this->texts($key, $fields, ['layer' => 'config']);
            $existing = $this->custom[$key] ?? null;

            $this->custom[$key] = new CustomPermission(
                key: $key,
                label: $texts['label'] ?? $existing?->label,
                group: $texts['group'] ?? $existing?->group,
                description: $texts['description'] ?? $existing?->description,
                panels: $existing->panels ?? [],
                plugin: $existing?->plugin,
                plugins: $existing->plugins ?? [],
            );
        }
    }

    /**
     * A page or a widget that only an excluded resource shows is on no list
     * once the resource is left out, and an entry under exclude for one
     * still names a class of the panel. An entry under overrides for one
     * the host did not leave out lists nothing, and is said like any entry
     * that matched nothing. The resource is asked for their names and for
     * nothing else, and a throw is not recorded: the class was left out.
     */
    private function seeClassesOf(string $resource): void
    {
        $this->seeWidgets(static fn (): array => $resource::getWidgets());

        try {
            foreach ($resource::getPages() as $registration) {
                $this->isExcluded($registration->getPage());
                $this->seeWidgetsOf($registration->getPage());
            }
        } catch (Throwable) {
            return;
        }
    }

    /**
     * The same for the widgets of a page that is left out. One such class
     * can be left out because it does not even load.
     */
    private function seeWidgetsOf(string $page): void
    {
        try {
            $lists = self::widgetsOf($page);
        } catch (Throwable) {
            return;
        }

        foreach ($lists as $widgets) {
            $this->seeWidgets($widgets);
        }
    }

    /**
     * One list of a class that is left out. It costs no other where it fails.
     *
     * @param  Closure(): array<mixed>  $widgets
     */
    private function seeWidgets(Closure $widgets): void
    {
        try {
            foreach ($widgets() as $widget) {
                $widget = $widget instanceof WidgetConfiguration ? $widget->widget : $widget;

                if (is_string($widget)) {
                    $this->isExcluded($widget);
                }
            }
        } catch (Throwable) {
            return;
        }
    }

    /**
     * A config entry that matched nothing would otherwise do nothing in
     * silence.
     */
    private function reportUnmatchedConfigEntries(): void
    {
        foreach (array_keys($this->overrides) as $class) {
            if (! isset($this->seen[$class])) {
                $this->findings[] = new Finding(FindingType::UnmatchedConfigEntry, $class, ['key' => 'overrides']);
            }
        }

        foreach ($this->excluded as $name) {
            if (! isset($this->seen[$name])) {
                $this->findings[] = new Finding(FindingType::UnmatchedConfigEntry, $name, ['key' => 'exclude']);
            }
        }

        $panels = Filament::getPanels();

        foreach ($this->skippedPanels as $id) {
            if (! isset($panels[$id])) {
                $this->findings[] = new Finding(FindingType::UnmatchedConfigEntry, $id, ['key' => 'exclude_panels']);
            }
        }
    }

    /**
     * An exact match on the name as written in the config. An excluded class
     * is read for nothing. An excluded resource alone is asked which pages
     * and widgets it shows, so an entry under exclude for one of them still
     * counts as matched.
     */
    private function isExcluded(string $name): bool
    {
        $excluded = in_array($name, $this->excluded, true);

        if ($excluded) {
            $this->seen[$name] = true;
        }

        return $excluded;
    }

    /**
     * The four keys the panels are read against, taken once per run. A
     * value of the wrong shape is recorded and left out, and the rest
     * stands.
     */
    private function readConfig(): void
    {
        $this->defaultAbilities = $this->names('default_abilities', 'list of abilities');
        $this->excluded = $this->names('exclude', 'list of class names and keys');
        $this->skippedPanels = $this->names('exclude_panels', 'list of panel ids');
        $this->overrides = [];

        foreach ($this->configured('overrides') as $class => $entry) {
            if (! is_string($class)) {
                // A class name with no "=>" after it: the finding names that class, not its place in the list.
                $this->findings[] = new Finding(FindingType::InvalidValue, is_string($entry) ? $entry : 'overrides', ['layer' => 'config', 'field' => 'overrides', 'expected' => 'class => fields']);

                continue;
            }

            $this->overrides[$class] = $entry;
        }
    }

    /**
     * One key of the config as the array it has to be. Anything else is
     * recorded, and the key is read as if the host's file had left it out:
     * with the value the package ships, which is the six abilities for
     * default_abilities and nothing for the others.
     *
     * @return array<array-key, mixed>
     */
    private function configured(string $key): array
    {
        $value = config('fin-protector.'.$key);

        if (is_array($value)) {
            return $value;
        }

        $this->findings[] = new Finding(FindingType::InvalidValue, $key, ['layer' => 'config', 'field' => $key, 'expected' => 'array']);

        $shipped = (require dirname(__DIR__, 2).'/config/fin-protector.php')[$key] ?? [];

        return is_array($shipped) ? $shipped : [];
    }

    /**
     * A list of names from the config. An entry that is not a string, is
     * empty or made only of blanks, or is a number as text ("2024") is
     * recorded and left out.
     *
     * @return list<string>
     */
    private function names(string $key, string $expected): array
    {
        $names = [];

        foreach ($this->configured($key) as $name) {
            if (! self::isName($name)) {
                $this->findings[] = new Finding(FindingType::InvalidValue, $key, ['layer' => 'config', 'field' => $key, 'expected' => $expected]);

                continue;
            }

            $names[] = $name;
        }

        return $names;
    }

    /**
     * Whether an entry of a list in the config names anything. One made only
     * of digits is no ability, no class and no key.
     */
    public static function isName(mixed $entry): bool
    {
        return is_string($entry) && trim($entry) !== '' && ! Text::isNumber($entry);
    }

    /**
     * The label, group and description of one custom permission. A value
     * that is not a string, and a field this version does not know, are
     * recorded and left out.
     *
     * @param  array<array-key, mixed>  $fields
     * @param  array<string, string>  $origin  where the entry was written, for the finding
     *
     * @return array{label: ?string, group: ?string, description: ?string}
     */
    private function texts(string $key, array $fields, array $origin, ?string $panel = null): array
    {
        $texts = ['label' => null, 'group' => null, 'description' => null];

        foreach ($fields as $name => $value) {
            if (! array_key_exists($name, $texts)) {
                $this->findings[] = new Finding(FindingType::UnknownArgument, $key, [...$origin, 'argument' => $name], $panel);

                continue;
            }

            if ($value !== null && ! is_string($value)) {
                $this->findings[] = new Finding(FindingType::InvalidValue, $key, [...$origin, 'field' => $name, 'expected' => 'string'], $panel);

                continue;
            }

            $texts[$name] = $value;
        }

        return $texts;
    }
}

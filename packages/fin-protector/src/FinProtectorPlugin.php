<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector;

use BackedEnum;
use Closure;
use Filament\Clusters\Cluster;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\Policies\RolePolicy;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Spatie\Permission\PermissionRegistrar;
use UnitEnum;
use WeakMap;

class FinProtectorPlugin implements Plugin
{
    use EvaluatesClosures;

    public const ID = 'fin-protector';

    protected bool $registersRolePolicy = false;

    protected string|Closure|null $navigationLabel = null;

    protected string|BackedEnum|Htmlable|Closure|null $navigationIcon = null;

    protected string|UnitEnum|Closure|null $navigationGroup = null;

    protected int|Closure|null $navigationSort = null;

    protected string|Closure|null $modelLabel = null;

    protected string|Closure|null $pluralModelLabel = null;

    /** @var class-string<Cluster>|null */
    protected ?string $cluster = null;

    protected ?string $slug = null;

    /** @var class-string|null */
    protected ?string $roleResource = null;

    protected TreeLayout|string|Closure|null $editorLayout = null;

    protected bool|Closure|null $compactEditor = null;

    protected string|false|null $accessPermission = null;

    /**
     * The plugin that is putting its resource on a panel right now. Filament
     * asks a resource for its cluster at that moment, before the panel is one
     * it can be asked for.
     */
    private static ?self $registering = null;

    /**
     * The gates this package put its own policy on. A policy the host put
     * on the role model, the shipped class by hand included, is in none.
     * The note lives as long as the Gate that holds the policy does.
     *
     * @var WeakMap<object, true>|null
     */
    private static ?WeakMap $gatesWithShippedPolicy = null;

    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function register(Panel $panel): void
    {
        self::$registering = $this;

        try {
            $panel->resources([$this->resolveRoleResource()]);
        } finally {
            self::$registering = null;
        }
    }

    /**
     * The plugin on a panel: the given one, or else the one being
     * registered, the current one or the default one. Null where that panel
     * does not carry the plugin.
     */
    public static function on(?Panel $panel = null): ?self
    {
        if ($panel === null && self::$registering !== null) {
            return self::$registering;
        }

        $panel ??= Filament::getCurrentOrDefaultPanel();
        $plugin = $panel->hasPlugin(self::ID) ? $panel->getPlugin(self::ID) : null;

        return $plugin instanceof self ? $plugin : null;
    }

    /**
     * The role resource in force on a panel: the host's class when that
     * panel's plugin names one that extends the package's, and the package's
     * own otherwise.
     *
     * @return class-string<RoleResource>
     */
    public static function roleResourceClass(?Panel $panel = null): string
    {
        return self::on($panel)?->resolveRoleResource() ?? RoleResource::class;
    }

    /**
     * Runs when the panel boots for a request, after every provider of the
     * host has booted, so a policy the host registered is always found first.
     */
    public function boot(Panel $panel): void
    {
        if (! $this->registersRolePolicy) {
            return;
        }

        $role = app(PermissionRegistrar::class)->getRoleClass();

        if (Gate::getPolicyFor($role) === null) {
            Gate::policy($role, RolePolicy::class);

            self::$gatesWithShippedPolicy ??= new WeakMap;
            self::$gatesWithShippedPolicy[Gate::getFacadeRoot()] = true;
        }
    }

    /**
     * Whether the policy on the role model was put there by a panel's
     * plugin, and not by the host.
     */
    public static function putRolePolicyItself(): bool
    {
        return self::$gatesWithShippedPolicy?->offsetExists(Gate::getFacadeRoot()) ?? false;
    }

    /**
     * Puts the package's own policy on the role model, when the role model
     * has none. Without a policy on the role model the roles screen is closed.
     */
    public function registerRolePolicy(bool $condition = true): static
    {
        $this->registersRolePolicy = $condition;

        return $this;
    }

    public function registersRolePolicy(): bool
    {
        return $this->registersRolePolicy;
    }

    /**
     * The host's own role screen, a class that extends the package's. Any
     * other class is not used: the package's own stays, and the registry
     * reports the name.
     *
     * @param  class-string  $resource
     */
    public function roleResource(string $resource): static
    {
        $this->roleResource = $resource;

        return $this;
    }

    /**
     * @return class-string|null
     */
    public function getRoleResource(): ?string
    {
        return $this->roleResource;
    }

    /**
     * @return class-string<RoleResource>
     */
    public function resolveRoleResource(): string
    {
        $named = $this->roleResource;

        return $named !== null && is_a($named, RoleResource::class, true) ? $named : RoleResource::class;
    }

    public function navigationLabel(string|Closure|null $label): static
    {
        $this->navigationLabel = $label;

        return $this;
    }

    public function getNavigationLabel(): ?string
    {
        return $this->evaluate($this->navigationLabel);
    }

    public function navigationIcon(string|BackedEnum|Htmlable|Closure|null $icon): static
    {
        $this->navigationIcon = $icon;

        return $this;
    }

    public function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return $this->evaluate($this->navigationIcon);
    }

    public function navigationGroup(string|UnitEnum|Closure|null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        return $this->evaluate($this->navigationGroup);
    }

    public function navigationSort(int|Closure|null $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function getNavigationSort(): ?int
    {
        return $this->evaluate($this->navigationSort);
    }

    public function modelLabel(string|Closure|null $label): static
    {
        $this->modelLabel = $label;

        return $this;
    }

    public function getModelLabel(): ?string
    {
        return $this->evaluate($this->modelLabel);
    }

    public function pluralModelLabel(string|Closure|null $label): static
    {
        $this->pluralModelLabel = $label;

        return $this;
    }

    public function getPluralModelLabel(): ?string
    {
        return $this->evaluate($this->pluralModelLabel);
    }

    /**
     * No closure: the routes of every panel are registered in one go, before
     * there is a request to evaluate one for.
     *
     * @param  class-string<Cluster>|null  $cluster
     */
    public function cluster(?string $cluster): static
    {
        $this->cluster = $cluster;

        return $this;
    }

    /**
     * @return class-string<Cluster>|null
     */
    public function getCluster(): ?string
    {
        return $this->cluster;
    }

    /**
     * The last part of the screen's address on this panel, "roles" when
     * nothing is set. No closure, for the reason the cluster takes none.
     * It may hold a slash. It may not be empty: the list would sit at the
     * panel's root, and every one-part address of the panel would be read
     * as a role's key.
     */
    public function slug(?string $slug): static
    {
        if ($slug !== null && trim($slug, "/ \t\n\r") === '') {
            throw new InvalidArgumentException('The slug of the roles screen is empty. Leave slug() out for "roles", or name a path such as "access/roles".');
        }

        $this->slug = $slug;

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    /**
     * How the role editor draws its tree on this panel: a layout, or its
     * value as a string. Left unset, or set to a value nobody knows, the
     * config's editor.layout decides.
     */
    public function editorLayout(TreeLayout|string|Closure|null $layout): static
    {
        $this->editorLayout = $layout;

        return $this;
    }

    /**
     * The layout set on this panel, or null where none is set or the value
     * names no layout.
     */
    public function getEditorLayout(): ?TreeLayout
    {
        $layout = $this->evaluate($this->editorLayout);

        if ($layout instanceof TreeLayout) {
            return $layout;
        }

        return is_string($layout) ? TreeLayout::tryFrom($layout) : null;
    }

    /**
     * The value editorLayout() was handed when it is no closure and names
     * no layout, for the registry to report. Null otherwise. A closure is
     * not asked here: its answer is read when the tree is drawn.
     *
     * @internal
     */
    public function getUnknownEditorLayout(): ?string
    {
        $layout = $this->editorLayout;

        return is_string($layout) && TreeLayout::tryFrom($layout) === null ? $layout : null;
    }

    /**
     * Whether the role editor uses the tighter spacing on this panel. It
     * changes the spacing only. Left unset, or set to null, the config's
     * editor.compact decides.
     */
    public function compactEditor(bool|Closure|null $condition = true): static
    {
        $this->compactEditor = $condition;

        return $this;
    }

    /**
     * Whether this panel's editor is compact, or null where nothing is set.
     * A closure's answer reads as the config's value does: true only is
     * compact.
     */
    public function isCompactEditor(): ?bool
    {
        $compact = $this->evaluate($this->compactEditor);

        return $compact === null ? null : $compact === true;
    }

    /**
     * The permission that opens this panel, stored as written, or false for
     * a panel that asks for none and is open to everyone of its guard. It
     * wins over the config's panels block. Left unset, or set to null, the
     * config decides, and without an entry there the key is built.
     */
    public function accessPermission(string|false|null $key): static
    {
        $this->accessPermission = $key;

        return $this;
    }

    /**
     * The key set on this panel, false where the panel asks for none, null
     * where nothing is set.
     */
    public function getAccessPermission(): string|false|null
    {
        return $this->accessPermission;
    }
}

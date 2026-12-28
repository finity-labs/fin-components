<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles;

use BackedEnum;
use Closure;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Resources\ResourceConfiguration;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Policies\RolePolicy;
use FinityLabs\FinProtector\Registry\KeyResolver;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Resources\Roles\Pages\CreateRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\ListRoles;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Resources\Roles\Schemas\RoleForm;
use FinityLabs\FinProtector\Resources\Roles\Schemas\RoleInfolist;
use FinityLabs\FinProtector\Resources\Roles\Tables\RolesTable;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;
use UnitEnum;

/**
 * The roles of the app, on the role model spatie is configured with. A host
 * that wants it otherwise extends this class and names its own through the
 * plugin, which is why the class is not final.
 *
 * The declaration names all six abilities itself, so the row has the same
 * six boxes whatever a host's default abilities are.
 */
#[Permissions(add: ['viewAny', 'view', 'create', 'update', 'delete', 'replicate'], only: ['viewAny', 'view', 'create', 'update', 'delete'])]
class RoleResource extends Resource
{
    protected static ?string $slug = 'roles';

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Roles are the app's and not a tenant's while spatie's teams are off.
     * Filament would otherwise look for a tenant relationship on the role
     * model and throw on a panel that has tenancy.
     */
    protected static bool $isScopedToTenant = false;

    /**
     * This screen's own flag. Filament keeps one on its base resource for
     * every resource that declares none, so skipAuthorization() called on
     * another resource of the app would open this screen as well. Set on
     * this class or on one that extends it, it comes after the refusals
     * of getAuthorizationResponse().
     */
    protected static bool $shouldSkipAuthorization = false;

    /**
     * The panel Filament handed over while it asks for something that takes
     * none: a resource's cluster is asked with no panel while the routes of
     * every panel are registered, and while the route name of a link to a
     * given panel is made, which can be another panel than the current one.
     */
    private static ?Panel $panelInHand = null;

    /**
     * Closed until the role model has a policy, and closed for an ability
     * that policy has no method for. Filament left alone allows both, and in
     * strict mode throws on both, so the answer is given before it is asked.
     * A Gate::before callback is not asked either: it would answer for an
     * ability nobody declared.
     */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        // The policy method an ability names, as Filament reads it: a backed enum by its value, any other enum by its name.
        $method = $action instanceof BackedEnum ? $action->value : ($action instanceof UnitEnum ? $action->name : $action);

        // With spatie's teams on the list still opens, to say why, and nothing else does.
        if (static::refusesTeams() && $method !== 'viewAny') {
            return Response::deny();
        }

        // The super admin role is not edited, deleted or restored while the config names it: not by a super admin, whom the Gate lets pass everything, and not under a host's policy that says yes. The pages, the buttons and a posted action all ask here. A restored role makes its old holders super admins again.
        if (in_array($method, ['update', 'delete', 'forceDelete', 'restore'], true) && SuperAdmin::isRole($record)) {
            return Response::deny();
        }

        $policy = Gate::getPolicyFor(static::getModel());

        if ($policy === null || ! is_string($method) || ! method_exists($policy, $method)) {
            return Response::deny();
        }

        // A policy a panel's plugin put there speaks only on a panel whose plugin asked for it. A worker that keeps the Gate from one request to the next would otherwise carry it from that panel into every other. The same class put there by the host speaks everywhere.
        if ($policy::class === RolePolicy::class && FinProtectorPlugin::putRolePolicyItself() && FinProtectorPlugin::on()?->registersRolePolicy() !== true) {
            return Response::deny();
        }

        return parent::getAuthorizationResponse($action, $record);
    }

    /**
     * Whether the screen refuses to work because spatie's teams feature is
     * on, as spatie's registrar reads it: it does not handle roles per team
     * yet. A host that does extends the class, answers false here, narrows
     * getEloquentQuery() to the team and gives a new role its team itself:
     * the create page saves the model, and spatie sets a role's team only in
     * its own create().
     */
    public static function refusesTeams(): bool
    {
        return app(PermissionRegistrar::class)->teams;
    }

    /**
     * The one query every list, page and action of the screen starts from.
     * A host narrows it in its own class. While the screen refuses, it finds
     * nothing.
     *
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return static::refusesTeams() ? $query->whereRaw('1 = 0') : $query;
    }

    /**
     * The key of each ability of this screen, as the editor shows it, so the
     * shipped policy asks for the keys the editor offers. Built from this
     * class alone, so a page of the panel does not read the whole app for
     * it. What a discovery class of the host's changes only the registry
     * knows, so with one the registry is read.
     *
     * @return array<string, string>
     */
    public static function permissionKeys(): array
    {
        if (config('fin-protector.resolvers.discovery') === null) {
            return app(KeyResolver::class)->ofResource(static::class);
        }

        foreach (app(PermissionRegistry::class)->entities() as $entry) {
            if ($entry->entity->class === static::class) {
                return $entry->keys;
            }
        }

        return [];
    }

    /**
     * The query with a users_count column: every model that holds the role,
     * counted on the pivot table. The role's own users relation reads one
     * guard's user model, so it counts a role of another guard as held by
     * nobody, and throws for a guard that has no model.
     *
     * @param  Builder<Model>  $query
     *
     * @return Builder<Model>
     */
    public static function withHolderCount(Builder $query): Builder
    {
        $pivot = (string) config('permission.table_names.model_has_roles');
        $role = $query->getModel();

        // As Eloquent's own withCount does, so the count is added to the role's columns and does not replace them.
        if ($query->getQuery()->columns === null) {
            $query->select($role->qualifyColumn('*'));
        }

        return $query->selectSub(
            $role->getConnection()->table($pivot)->selectRaw('count(*)')->whereColumn($pivot.'.'.app(PermissionRegistrar::class)->pivotRole, $role->getQualifiedKeyName()),
            'users_count',
        );
    }

    /**
     * How many models hold one role, counted the same way.
     */
    public static function holderCount(Model $role): int
    {
        return $role->getConnection()
            ->table((string) config('permission.table_names.model_has_roles'))
            ->where(app(PermissionRegistrar::class)->pivotRole, $role->getKey())
            ->count();
    }

    /**
     * The slug the plugin of that panel names. Asked per panel: the routes
     * of every panel are registered in one go, whichever panel is current.
     */
    public static function getSlug(?Panel $panel = null): string
    {
        return FinProtectorPlugin::on($panel)?->getSlug() ?? parent::getSlug($panel);
    }

    public static function getCluster(): ?string
    {
        return FinProtectorPlugin::on(self::$panelInHand)?->getCluster() ?? parent::getCluster();
    }

    public static function registerRoutes(Panel $panel, ?Closure $registerPageRoutes = null, ?ResourceConfiguration $configuration = null): void
    {
        self::withPanel($panel, static fn () => parent::registerRoutes($panel, $registerPageRoutes, $configuration));
    }

    public static function getRouteBaseName(?Panel $panel = null): string
    {
        return self::withPanel($panel, static fn (): string => parent::getRouteBaseName($panel));
    }

    public static function getNavigationLabel(): string|Htmlable
    {
        return FinProtectorPlugin::on()?->getNavigationLabel() ?? parent::getNavigationLabel();
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return FinProtectorPlugin::on()?->getNavigationIcon() ?? parent::getNavigationIcon();
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return FinProtectorPlugin::on()?->getNavigationGroup() ?? parent::getNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        return FinProtectorPlugin::on()?->getNavigationSort() ?? parent::getNavigationSort();
    }

    public static function getModelLabel(): string
    {
        return FinProtectorPlugin::on()?->getModelLabel() ?? static::$modelLabel ?? __('fin-protector::roles.model.label');
    }

    public static function getPluralModelLabel(): string
    {
        return FinProtectorPlugin::on()?->getPluralModelLabel() ?? static::$pluralModelLabel ?? __('fin-protector::roles.model.plural_label');
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     *
     * @return TReturn
     */
    private static function withPanel(?Panel $panel, callable $callback): mixed
    {
        $previous = self::$panelInHand;
        self::$panelInHand = $panel ?? $previous;

        try {
            return $callback();
        } finally {
            self::$panelInHand = $previous;
        }
    }

    public static function getModel(): string
    {
        return app(PermissionRegistrar::class)->getRoleClass();
    }

    public static function form(Schema $schema): Schema
    {
        return RoleForm::configure($schema);
    }

    /**
     * What the view page shows. With it the page is an infolist, and the
     * form is not drawn there disabled.
     */
    public static function infolist(Schema $schema): Schema
    {
        return RoleInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RolesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'view' => ViewRole::route('/{record}'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}

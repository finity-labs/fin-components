<?php

declare(strict_types=1);

use Filament\Actions\Action;
use Filament\Actions\ReplicateAction;
use FinityLabs\FinProtector\Enums\PolicyState;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Policies\RolePolicy;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Resources\Roles\Pages\CreateRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\ListRoles;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\RenamingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Access\BackedAbility;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Access\FiveMethodRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Access\NamedAbility;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Access\RefusingRoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Access\SixMethodRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\SubRole;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Auth\Access\Gate as AccessGate;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * A user who holds the named abilities of the roles row, through a role.
 *
 * @param  list<string>  $abilities
 */
function finProtectorRolesUser(array $abilities = [], string $prefix = 'laravel-permission.role.'): User
{
    $registrar = app(PermissionRegistrar::class);
    $user = User::create(['name' => 'U', 'email' => 'u'.uniqid().'@example.test']);

    if ($abilities !== []) {
        $holder = $registrar->getRoleClass()::create(['name' => 'holder'.uniqid(), 'guard_name' => 'web']);

        foreach ($abilities as $ability) {
            $holder->givePermissionTo($registrar->getPermissionClass()::findOrCreate($prefix.$ability, 'web'));
        }

        $user->assignRole($holder);
    }

    return $user;
}

/**
 * The four addresses of the roles screen on a panel.
 *
 * @return list<string>
 */
function finProtectorRolesUrls(string $panel, Role $role): array
{
    return ['/'.$panel.'/roles', '/'.$panel.'/roles/create', '/'.$panel.'/roles/'.$role->getKey(), '/'.$panel.'/roles/'.$role->getKey().'/edit'];
}

const FIN_PROTECTOR_ROLE_ABILITIES = ['viewAny', 'view', 'create', 'update', 'delete', 'replicate'];

it('is closed and hidden while the role model has no policy', function (bool $strict, bool $superAdmin, bool $debug): void {
    // The answer is the same with debug on: no page says why, and nothing opens to say it.
    config()->set('app.debug', $debug);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user = finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES);

    if ($superAdmin) {
        Gate::before(fn (): bool => true);
    }

    if ($strict) {
        filament()->getPanel('access')->strictAuthorization();
    }

    foreach (finProtectorRolesUrls('access', $role) as $url) {
        $this->actingAs($user)->get($url)->assertForbidden();
    }

    // The rest of the panel is as it was: a closed screen is no exception on another page.
    $this->actingAs($user)->get('/access')->assertOk();

    $this->usesPanel('access', $user);

    $urls = [];

    foreach (filament()->getNavigation() as $group) {
        foreach ($group->getItems() as $item) {
            $urls[] = (string) $item->getUrl();
        }
    }

    expect(RoleResource::canAccess())->toBeFalse()
        ->and(array_filter($urls, fn (string $url): bool => str_ends_with($url, '/roles')))->toBe([])
        // Refused before anything asks for a key: the registry is not read.
        ->and(app()->resolved(PermissionRegistry::class))->toBeFalse();
})->with(['plain' => [false], 'strict' => [true]])->with(['a user who holds all six keys' => [false], 'a Gate::before super admin' => [true]])->with(['debug off' => [false], 'debug on' => [true]]);

it('refuses an ability the policy has no method for, to everyone', function (bool $strict, bool $superAdmin): void {
    Gate::policy(Role::class, FiveMethodRolePolicy::class);

    if ($superAdmin) {
        Gate::before(fn (): bool => true);
    }

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user = finProtectorRolesUser(['viewAny', 'view', 'create', 'update', 'delete']);

    if ($strict) {
        filament()->getPanel('access')->strictAuthorization();
    }

    foreach (finProtectorRolesUrls('access', $role) as $url) {
        $this->actingAs($user)->get($url)->assertOk();
    }

    $this->usesPanel('access', $user);

    expect(RoleResource::canReplicate($role))->toBeFalse()
        ->and(RoleResource::getAuthorizationResponse('replicate', $role)->denied())->toBeTrue()
        ->and(RoleResource::getAuthorizationResponse('restore', $role)->denied())->toBeTrue()
        ->and(RoleResource::canViewAny())->toBeTrue()
        ->and(RoleResource::canView($role))->toBeTrue()
        ->and(RoleResource::canCreate())->toBeTrue()
        ->and(RoleResource::canEdit($role))->toBeTrue()
        ->and(RoleResource::canDelete($role))->toBeTrue();
})->with(['plain' => [false], 'strict' => [true]])->with(['a user who holds the five' => [false], 'a Gate::before super admin' => [true]]);

it('asks the policy for an ability it has a method for', function (): void {
    Gate::policy(Role::class, SixMethodRolePolicy::class);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $lister = finProtectorRolesUser(['viewAny']);

    $this->actingAs($lister)->get('/access/roles')->assertOk();

    foreach (array_slice(finProtectorRolesUrls('access', $role), 1) as $url) {
        $this->actingAs($lister)->get($url)->assertForbidden();
    }

    $this->usesPanel('access', $lister);

    expect(RoleResource::canViewAny())->toBeTrue()
        ->and(RoleResource::canReplicate($role))->toBeFalse()
        ->and(RoleResource::canEdit($role))->toBeFalse();

    $this->usesPanel('access', finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES));

    expect(RoleResource::canReplicate($role))->toBeTrue()
        ->and(RoleResource::canEdit($role))->toBeTrue();
});

it('answers an ability handed over as an enum as Filament reads it, a backed enum by its value and any other by its name', function (string $policy, bool $copies): void {
    Gate::policy(Role::class, $policy);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $this->usesPanel('access', finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES));

    // The list has a method in both policies. Replicate has one only in the second, and without it nobody is let through.
    expect(RoleResource::can(BackedAbility::List))->toBe(RoleResource::can('viewAny'))->toBeTrue()
        ->and(RoleResource::can(NamedAbility::viewAny))->toBeTrue()
        ->and(RoleResource::can(BackedAbility::Copy, $role))->toBe(RoleResource::can('replicate', $role))->toBe($copies)
        ->and(RoleResource::can(NamedAbility::replicate, $role))->toBe($copies);

    $this->usesPanel('access', finProtectorRolesUser([]));

    expect(RoleResource::can(BackedAbility::List))->toBeFalse()
        ->and(RoleResource::can(NamedAbility::viewAny))->toBeFalse();
})->with(['a policy with no replicate' => [FiveMethodRolePolicy::class, false], 'a policy with all six' => [SixMethodRolePolicy::class, true]]);

it('refuses an enum ability like its text while the role model has no policy, and under the teams refusal', function (): void {
    $this->usesPanel('access', finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES));

    expect(RoleResource::can(BackedAbility::List))->toBeFalse()
        ->and(RoleResource::can(NamedAbility::viewAny))->toBeFalse();

    Gate::policy(Role::class, SixMethodRolePolicy::class);

    // Under the teams refusal only the list opens, by whatever form its ability is asked for.
    expect(RefusingRoleResource::can(BackedAbility::List))->toBeTrue()
        ->and(RefusingRoleResource::can(NamedAbility::viewAny))->toBeTrue()
        ->and(RefusingRoleResource::can(BackedAbility::Copy, Role::make()))->toBeFalse()
        ->and(RefusingRoleResource::can(NamedAbility::replicate, Role::make()))->toBeFalse()
        ->and(RoleResource::can(BackedAbility::Copy, Role::make()))->toBeTrue();
});

it('refuses for teams exactly while spatie\'s registrar works per team, not by reading the config again', function (): void {
    $registrar = app(PermissionRegistrar::class);
    $registrar->teams = true;

    expect(config('permission.teams'))->toBeFalse()
        ->and(RoleResource::refusesTeams())->toBeTrue();

    $registrar->teams = false;
    config()->set('permission.teams', true);

    expect(RoleResource::refusesTeams())->toBeFalse();

    $registrar->initializeCache();

    expect(RoleResource::refusesTeams())->toBeTrue();
});

it('stays closed to who holds no key when another resource of the app skips its checks', function (): void {
    Gate::policy(Role::class, SixMethodRolePolicy::class);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user = finProtectorRolesUser();

    try {
        // Filament keeps this flag once, on its base resource, for every resource that declares none of its own.
        ThingResource::skipAuthorization();

        foreach (finProtectorRolesUrls('access', $role) as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }

        $this->usesPanel('access', $user);

        expect(ThingResource::shouldSkipAuthorization())->toBeTrue()
            ->and(RoleResource::shouldSkipAuthorization())->toBeFalse()
            ->and(RoleResource::canViewAny())->toBeFalse()
            ->and(RoleResource::canCreate())->toBeFalse()
            ->and(RoleResource::canView($role))->toBeFalse()
            ->and(RoleResource::canEdit($role))->toBeFalse()
            ->and(RoleResource::canDelete($role))->toBeFalse()
            ->and(RoleResource::canReplicate($role))->toBeFalse();
    } finally {
        ThingResource::skipAuthorization(false);
    }
});

it('takes the flag when the roles screen itself is told to skip its checks, behind its own two refusals', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->usesPanel('access', finProtectorRolesUser());

    $open = fn (): array => array_values(array_filter(
        FIN_PROTECTOR_ROLE_ABILITIES,
        fn (string $ability): bool => RoleResource::getAuthorizationResponse($ability, in_array($ability, ['viewAny', 'create'], true) ? null : $role)->allowed(),
    ));

    try {
        RoleResource::skipAuthorization();

        // With no policy nobody gets in, whatever the flag says. And the flag is this screen's, not every resource's.
        expect($open())->toBe([])
            ->and(ThingResource::shouldSkipAuthorization())->toBeFalse();

        Gate::policy(Role::class, FiveMethodRolePolicy::class);

        expect($open())->toBe(['viewAny', 'view', 'create', 'update', 'delete']);

        Gate::policy(Role::class, SixMethodRolePolicy::class);

        expect($open())->toBe(FIN_PROTECTOR_ROLE_ABILITIES);
    } finally {
        RoleResource::skipAuthorization(false);
    }
});

it('refuses a save once the permission is gone, on a page that was already open', function (): void {
    Gate::policy(Role::class, SixMethodRolePolicy::class);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user = finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES);

    $this->usesPanel('access', $user);

    $edit = Livewire::test(EditRole::class, ['record' => $role->getKey()])->assertOk()->set('data.name', 'taken over');

    $user->roles()->detach();
    $user->unsetRelation('roles')->unsetRelation('permissions');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    // After one refused round trip a Livewire test object answers 404, so the first call is the one asserted.
    $edit->call('save')->assertForbidden();

    expect(Role::query()->whereKey($role->getKey())->value('name'))->toBe('editor');
});

it('lets in who holds the six keys when the shipped policy is on, and nobody else', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $holder = finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES);
    $other = finProtectorRolesUser([]);

    $this->actingAs($other)->get('/guarded/roles')->assertForbidden();

    expect(Gate::getPolicyFor(Role::class))->toBeInstanceOf(RolePolicy::class);

    foreach (finProtectorRolesUrls('guarded', $role) as $url) {
        $this->actingAs($holder)->get($url)->assertOk();
        $this->actingAs($other)->get($url)->assertForbidden();
    }

    $this->usesPanel('guarded', $holder);

    expect(RoleResource::canReplicate($role))->toBeTrue()
        ->and(RoleResource::permissionKeys())->toBe(array_combine(FIN_PROTECTOR_ROLE_ABILITIES, array_map(fn (string $ability): string => 'laravel-permission.role.'.$ability, FIN_PROTECTOR_ROLE_ABILITIES)));
});

it('reads the shipped policy as a policy, so the roles row carries no mark', function (): void {
    $this->usesPanel('guarded', finProtectorRolesUser([]));

    // The panel's plugin put the policy there at its boot, and a registry read before that would not know it.
    app(PermissionRegistry::class)->forget();

    $report = finProtectorEntry(RoleResource::class, 'guarded')?->policy;

    expect($report?->policy)->toBe(RolePolicy::class)
        ->and($report->state)->toBe(PolicyState::Policy)
        ->and($report->gaps)->toBe([]);
});

it('keeps the screen of a skipped panel on the keys another panel\'s row builds, and closes it under the shipped policy once no panel that is read carries it', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $holder = finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES);

    // The keys are the class's, the same on every panel. Two more panels of this harness carry the screen.
    config()->set('fin-protector.exclude_panels', ['guarded']);

    $this->actingAs($holder)->get('/guarded/roles')->assertOk();

    expect(finProtectorEntry(RoleResource::class, 'guarded'))->toBeNull()
        ->and(finProtectorEntry(RoleResource::class, 'access'))->not->toBeNull();

    // With every panel that carries the screen left out there is no row, so the policy has no key to ask for.
    config()->set('fin-protector.exclude_panels', ['admin', 'access', 'guarded']);
    app(PermissionRegistry::class)->forget();

    foreach (finProtectorRolesUrls('guarded', $role) as $url) {
        $this->actingAs($holder)->get($url)->assertForbidden();
    }

    $this->usesPanel('guarded', $holder);

    expect(RoleResource::permissionKeys())->toBe([])
        ->and($holder->can('laravel-permission.role.viewAny'))->toBeTrue()
        ->and(RoleResource::canViewAny())->toBeFalse();
});

it('gives each of the six abilities to the holder of its own key only', function (string $ability): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->usesPanel('guarded', $user = finProtectorRolesUser([$ability]));

    $answers = [];

    foreach (FIN_PROTECTOR_ROLE_ABILITIES as $asked) {
        $answers[$asked] = $user->can($asked, in_array($asked, ['viewAny', 'create'], true) ? Role::class : $role);
    }

    expect(array_keys(array_filter($answers)))->toBe([$ability]);
})->with(FIN_PROTECTOR_ROLE_ABILITIES);

it('asks for the key the editor offers when the host renames one', function (): void {
    config()->set('fin-protector.overrides', [RoleResource::class => ['keys' => ['viewAny' => 'roles.list']]]);

    $registrar = app(PermissionRegistrar::class);
    $renamed = User::create(['name' => 'R', 'email' => 'r@example.test']);
    $renamed->givePermissionTo($registrar->getPermissionClass()::findOrCreate('roles.list', 'web'));
    $derived = finProtectorRolesUser(['viewAny']);

    $this->actingAs($renamed)->get('/guarded/roles')->assertOk();
    $this->actingAs($derived)->get('/guarded/roles')->assertForbidden();

    expect(RoleResource::permissionKeys()['viewAny'])->toBe('roles.list');
});

it('refuses an ability the roles row has no key for, to everyone', function (): void {
    // A host that takes an ability off the row leaves no key for it, and nobody holds a key that does not exist.
    config()->set('fin-protector.overrides', [RoleResource::class => ['except' => ['delete']]]);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->usesPanel('guarded', $user = finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES));

    expect(RoleResource::permissionKeys())->not->toHaveKey('delete')
        ->and($user->can('delete', $role))->toBeFalse()
        ->and($user->can('update', $role))->toBeTrue();
});

it('never takes the place of a policy the role model already has', function (string $case): void {
    $registrar = app(PermissionRegistrar::class);

    if ($case === 'registered for the class') {
        Gate::policy(Role::class, FiveMethodRolePolicy::class);
    }

    if ($case === 'registered for a parent of the class') {
        Gate::policy(Role::class, FiveMethodRolePolicy::class);
        $registrar->setRoleClass(SubRole::class);
    }

    if ($case === 'guessed by the host') {
        Gate::guessPolicyNamesUsing(fn (string $class): array => $class === Role::class ? [FiveMethodRolePolicy::class] : []);
    }

    $this->usesPanel('guarded', finProtectorRolesUser([]));

    expect(Gate::getPolicyFor($registrar->getRoleClass()))->toBeInstanceOf(FiveMethodRolePolicy::class)
        ->and(Gate::getPolicyFor($registrar->getRoleClass()))->not->toBeInstanceOf(RolePolicy::class);
})->with(['registered for the class', 'registered for a parent of the class', 'guessed by the host']);

it('puts the shipped policy on the role model spatie is configured with', function (): void {
    app(PermissionRegistrar::class)->setRoleClass(SubRole::class);

    $this->usesPanel('guarded', finProtectorRolesUser([]));

    expect(Gate::getPolicyFor(SubRole::class))->toBeInstanceOf(RolePolicy::class)
        ->and(Gate::getPolicyFor(Role::class))->toBeNull();
});

it('gives way to a policy the host registers after the panel booted, and leaves it there when the panel boots again', function (): void {
    $this->usesPanel('guarded', finProtectorRolesUser([]));

    expect(Gate::getPolicyFor(Role::class))->toBeInstanceOf(RolePolicy::class);

    Gate::policy(Role::class, SixMethodRolePolicy::class);

    expect(Gate::getPolicyFor(Role::class))->toBeInstanceOf(SixMethodRolePolicy::class);

    // A worker that keeps the app between requests boots the panel again for the next one.
    $panel = filament()->getPanel('guarded');
    $panel->getPlugin('fin-protector')->boot($panel);

    expect(Gate::getPolicyFor(Role::class))->toBeInstanceOf(SixMethodRolePolicy::class);
});

it('puts no policy on the role model on a panel where the option is off, or outside a panel', function (): void {
    expect(Gate::getPolicyFor(Role::class))->toBeNull()
        ->and(filament()->getPanel('access')->getPlugin('fin-protector')->registersRolePolicy())->toBeFalse()
        ->and(filament()->getPanel('guarded')->getPlugin('fin-protector')->registersRolePolicy())->toBeTrue()
        ->and(FinProtectorPlugin::make()->registerRolePolicy()->registerRolePolicy(false)->registersRolePolicy())->toBeFalse();

    $this->usesPanel('access', finProtectorRolesUser([]));

    expect(Gate::getPolicyFor(Role::class))->toBeNull();
});

it('keeps the screen closed on a panel that did not ask for the shipped policy, after a request on a panel that did in the same process', function (bool $superAdmin): void {
    if ($superAdmin) {
        Gate::before(fn (): bool => true);
    }

    $holder = finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES);

    // The first request, on the panel whose plugin puts the shipped policy on the role model.
    $this->usesPanel('guarded', $holder);
    $first = RoleResource::canViewAny();

    // The next one, on a panel that did not ask, with the Gate the first one left: its plugin boots as for any request.
    $panel = filament()->getPanel('access');
    $panel->getPlugin('fin-protector')->boot($panel);
    $this->usesPanel('access', $holder);

    expect(Gate::getPolicyFor(Role::class))->toBeInstanceOf(RolePolicy::class)
        ->and($first)->toBeTrue()
        ->and(RoleResource::canViewAny())->toBeFalse()
        ->and(RoleResource::canCreate())->toBeFalse();

    $this->get('/access/roles')->assertForbidden();

    // And back on the panel that asked, the same Gate still opens it.
    $this->usesPanel('guarded', $holder);

    expect(RoleResource::canViewAny())->toBeTrue();
})->with(['a holder of the six keys' => [false], 'a Gate::before super admin' => [true]]);

it('leaves the screen of a host that put the shipped policy on the role model by hand as it was, on a panel with the option off', function (bool $otherPanelAsked): void {
    Gate::policy(Role::class, RolePolicy::class);

    $holder = finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES);

    if ($otherPanelAsked) {
        // A request on the panel that asks finds the host's registration and adds nothing of its own.
        $this->usesPanel('guarded', $holder);
    }

    $this->usesPanel('access', $holder);

    expect(RoleResource::canViewAny())->toBeTrue()
        ->and(RoleResource::canCreate())->toBeTrue();

    $this->get('/access/roles')->assertOk();

    $this->usesPanel('access', finProtectorRolesUser([]));

    expect(RoleResource::canViewAny())->toBeFalse();
})->with(['no panel asks for the shipped policy' => [false], 'after a request on a panel that asks' => [true]]);

it('remembers which Gate a plugin put the shipped policy on, and no other Gate of the process', function (): void {
    $this->usesPanel('guarded', finProtectorRolesUser([]));

    $first = Gate::getFacadeRoot();

    expect(FinProtectorPlugin::putRolePolicyItself())->toBeTrue();

    // A second Gate while the first is still alive, as a second application in one process has.
    Gate::swap(new AccessGate($this->app, fn (): ?User => null));

    expect(Gate::getFacadeRoot())->not->toBe($first)
        ->and(FinProtectorPlugin::putRolePolicyItself())->toBeFalse();
});

it('leaves a policy of the host that extends the shipped one alone, on a panel with the option off', function (): void {
    Gate::policy(Role::class, get_class(new class extends RolePolicy {}));

    $this->usesPanel('access', finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES));

    expect(RoleResource::canViewAny())->toBeTrue();

    $this->usesPanel('access', finProtectorRolesUser([]));

    expect(RoleResource::canViewAny())->toBeFalse();
});

it('reads no registry on a panel page when the shipped policy is on', function (): void {
    // The navigation asks the policy on every page of the panel, and the policy asks for the keys of one class, the Roles screen's.
    // With the option off the screen refuses before anything asks: the first test of this file holds that.
    $this->actingAs(finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES))->get('/guarded')->assertOk();

    expect(app()->resolved(PermissionRegistry::class))->toBeFalse();
});

it('reads the registry on that page where the app has a discovery class of its own', function (): void {
    // Only the registry knows what such a class changed.
    config()->set('fin-protector.resolvers', ['discovery' => RenamingDiscovery::class]);

    $this->actingAs(finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES))->get('/guarded')->assertOk();

    expect(app()->resolved(PermissionRegistry::class))->toBeTrue();
});

it('has a check on every action of every page', function (): void {
    Gate::policy(Role::class, SixMethodRolePolicy::class);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->usesPanel('access', finProtectorRolesUser(FIN_PROTECTOR_ROLE_ABILITIES));

    $unchecked = [];
    $checked = [];
    $authorization = new ReflectionProperty(Action::class, 'authorization');

    $sweep = function (string $place, object $page, array $actions) use (&$unchecked, &$checked, $authorization, $role): void {
        foreach ($actions as $action) {
            if (! $action instanceof Action) {
                continue;
            }

            // A row's action has no record until a row is drawn.
            if ($action->getRecord() === null && str_contains($place, 'row')) {
                $action = (clone $action)->record($role);
            }

            $own = $authorization->getValue($action) !== null;
            $default = $page->getDefaultActionAuthorizationResponse($action) !== null;

            if ($own || $default) {
                $checked[] = $place.':'.$action->getName();
            } else {
                $unchecked[] = $place.':'.$action->getName();
            }
        }
    };

    $pages = [
        'list' => Livewire::test(ListRoles::class)->instance(),
        'create' => Livewire::test(CreateRole::class)->instance(),
        'view' => Livewire::test(ViewRole::class, ['record' => $role->getKey()])->instance(),
        'edit' => Livewire::test(EditRole::class, ['record' => $role->getKey()])->instance(),
    ];

    foreach ($pages as $place => $page) {
        $sweep($place.' header', $page, $page->getCachedHeaderActions());
    }

    $table = $pages['list']->getTable();
    $sweep('list row', $pages['list'], $table->getFlatRecordActions());
    $sweep('list bulk', $pages['list'], $table->getFlatBulkActions());
    $sweep('list table header', $pages['list'], $table->getHeaderActions());
    $sweep('list toolbar', $pages['list'], $table->getToolbarActions());
    $sweep('list empty state', $pages['list'], $table->getEmptyStateActions());

    // The form's own buttons call a page method, and the page checks on every round trip.
    $form = [];

    foreach (['create', 'edit'] as $place) {
        foreach ((new ReflectionMethod($pages[$place], 'getFormActions'))->invoke($pages[$place]) as $action) {
            $form[] = $place.':'.$action->getName();
        }
    }

    sort($checked);
    sort($form);

    expect($unchecked)->toBe([])
        ->and($form)->toBe(['create:cancel', 'create:create', 'create:createAnother', 'edit:cancel', 'edit:save'])
        // Every action of the screen, by where it sits. A plan that adds one adds it here.
        ->and($checked)->toBe([
            'edit header:delete',
            'edit header:replicate',
            'edit header:view',
            'list header:create',
            'list row:delete',
            'list row:edit',
            'list row:replicate',
            'list row:view',
            'view header:edit',
            'view header:replicate',
        ]);
});

it('shows each action to the holder of its ability and to nobody else', function (string $ability, array $shown): void {
    Gate::policy(Role::class, SixMethodRolePolicy::class);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->usesPanel('access', finProtectorRolesUser(['viewAny', 'view', 'update', $ability]));

    $visible = [];
    $list = Livewire::test(ListRoles::class)->instance();

    foreach ($list->getCachedHeaderActions() as $action) {
        $visible['list header:'.$action->getName()] = $action->isVisible();
    }

    foreach ($list->getTable()->getFlatRecordActions() as $action) {
        $visible['list row:'.$action->getName()] = (clone $action)->record($role)->isVisible();
    }

    foreach (['view' => ViewRole::class, 'edit' => EditRole::class] as $place => $page) {
        foreach (Livewire::test($page, ['record' => $role->getKey()])->instance()->getCachedHeaderActions() as $action) {
            $visible[$place.' header:'.$action->getName()] = $action->isVisible();
        }
    }

    $always = ['list row:view', 'list row:edit', 'view header:edit', 'edit header:view'];
    $expected = [...$always, ...$shown];
    $seen = array_keys(array_filter($visible));
    sort($expected);
    sort($seen);

    expect($seen)->toBe($expected);
})->with([
    'create' => ['create', ['list header:create']],
    'delete' => ['delete', ['list row:delete', 'edit header:delete']],
    'replicate' => ['replicate', ['list row:replicate', 'view header:replicate', 'edit header:replicate']],
    'nothing more' => ['view', []],
]);

it('has no Duplicate for anyone under a policy with no replicate, wherever the action sits', function (bool $superAdmin): void {
    Gate::policy(Role::class, FiveMethodRolePolicy::class);

    if ($superAdmin) {
        Gate::before(fn (): bool => true);
    }

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->usesPanel('access', finProtectorRolesUser(['viewAny', 'view', 'create', 'update', 'delete']));

    Livewire::test(ListRoles::class)->assertTableActionHidden('replicate', $role)->assertTableActionVisible('delete', $role);
    Livewire::test(ViewRole::class, ['record' => $role->getKey()])->assertActionHidden('replicate')->assertActionVisible('edit');
    Livewire::test(EditRole::class, ['record' => $role->getKey()])->assertActionHidden('replicate')->assertActionVisible('delete');
})->with(['a user who holds the five' => [false], 'a Gate::before super admin' => [true]]);

it('writes nothing when an action is called by someone who may not', function (): void {
    Gate::policy(Role::class, SixMethodRolePolicy::class);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->usesPanel('access', finProtectorRolesUser(['viewAny', 'view', 'update']));

    // The buttons are not drawn, so the calls are made as a forged request makes them.
    Livewire::test(ListRoles::class)->call('mountAction', 'delete', [], ['table' => true, 'recordKey' => (string) $role->getKey()])->call('callMountedAction');
    Livewire::test(ListRoles::class)->call('mountAction', 'replicate', [], ['table' => true, 'recordKey' => (string) $role->getKey()])->set('mountedActions.0.data.name', 'copy')->call('callMountedAction');
    Livewire::test(EditRole::class, ['record' => $role->getKey()])->call('mountAction', 'delete')->call('callMountedAction');
    Livewire::test(EditRole::class, ['record' => $role->getKey()])->call('mountAction', 'replicate')->set('mountedActions.0.data.name', 'copy')->call('callMountedAction');
    Livewire::test(ViewRole::class, ['record' => $role->getKey()])->call('mountAction', 'replicate')->set('mountedActions.0.data.name', 'copy')->call('callMountedAction');

    expect(Role::query()->where('guard_name', 'web')->whereIn('name', ['editor', 'copy'])->pluck('name')->all())->toBe(['editor']);
});

it('sends the maker of a copy to its edit page if they may edit it, else to the list', function (string $from, array $abilities, string $page): void {
    Gate::policy(Role::class, SixMethodRolePolicy::class);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->usesPanel('access', finProtectorRolesUser(['viewAny', 'replicate', ...$abilities]));

    $copied = $from === 'list'
        ? Livewire::test(ListRoles::class)->callTableAction('replicate', $role, data: ['name' => 'copy'])->assertHasNoTableActionErrors()
        : Livewire::test(ViewRole::class, ['record' => $role->getKey()])->callAction('replicate', data: ['name' => 'copy'])->assertHasNoActionErrors();
    $copy = Role::query()->where('name', 'copy')->sole();

    $copied->assertRedirect($page === 'edit' ? RoleResource::getUrl('edit', ['record' => $copy]) : RoleResource::getUrl('index'));
})->with([
    'may edit, from the list' => ['list', ['view', 'update'], 'edit'],
    'may edit, from the source\'s view page' => ['view', ['view', 'update'], 'edit'],
    'may only view, from the list' => ['list', ['view'], 'index'],
    'may only view, from the source\'s view page' => ['view', ['view'], 'index'],
    'may open the list and nothing else' => ['list', [], 'index'],
]);

it('opens no page of the screen without viewAny, so whoever reaches Duplicate may open the list', function (): void {
    Gate::policy(Role::class, SixMethodRolePolicy::class);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->usesPanel('access', finProtectorRolesUser(['view', 'update', 'replicate']));

    $this->get(RoleResource::getUrl('index'))->assertForbidden();
    $this->get(RoleResource::getUrl('view', ['record' => $role]))->assertForbidden();
    $this->get(RoleResource::getUrl('edit', ['record' => $role]))->assertForbidden();
});

it('shows what each form of an action check does with a method the policy lacks', function (): void {
    Gate::policy(Role::class, FiveMethodRolePolicy::class);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user = finProtectorRolesUser(['viewAny', 'view', 'create', 'update', 'delete']);
    $this->usesPanel('access', $user);

    $page = Livewire::test(ListRoles::class)->instance();
    $make = fn (): ReplicateAction => ReplicateAction::make()->livewire($page)->record($role);

    expect($make()->authorize('replicate')->isAuthorized())->toBeFalse()
        ->and($make()->authorize(fn (): bool => RoleResource::canReplicate($role))->isAuthorized())->toBeFalse()
        ->and($make()->isAuthorized())->toBeFalse();

    Gate::before(fn (): bool => true);

    // The string form goes to the gate and passes the resource by, which is why src has none.
    expect($make()->authorize('replicate')->isAuthorized())->toBeTrue()
        ->and($make()->authorize(fn (): bool => RoleResource::canReplicate($role))->isAuthorized())->toBeFalse()
        ->and($make()->isAuthorized())->toBeFalse();
});

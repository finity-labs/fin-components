<?php

declare(strict_types=1);

use Filament\Exceptions\NoDefaultPanelSetException;
use Filament\Facades\Filament;
use Filament\PanelRegistry;
use Filament\Resources\Resource;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Policies\RolePolicy;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Resources\Roles\Pages\CreateRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\ListRoles;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Options\AccessCluster;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Options\NarrowRoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\SubRole;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * A signed-in user on a panel, with a policy on the role model that lets
 * everyone do everything.
 */
function finProtectorOpensRolesOn(string $panel): User
{
    Gate::policy(Role::class, OpenRolePolicy::class);
    $admin = User::create(['name' => 'Admin', 'email' => 'admin'.uniqid().'@example.test']);
    test()->usesPanel($panel, $admin);

    return $admin;
}

/**
 * What the roles screen answers Filament for its place in the navigation
 * and its words, on the current panel.
 *
 * @return array<string, mixed>
 */
function finProtectorScreenAnswers(): array
{
    return [
        'label' => (string) RoleResource::getNavigationLabel(),
        'icon' => RoleResource::getNavigationIcon(),
        'group' => RoleResource::getNavigationGroup(),
        'sort' => RoleResource::getNavigationSort(),
        'model' => RoleResource::getModelLabel(),
        'plural' => RoleResource::getPluralModelLabel(),
        'cluster' => RoleResource::getCluster(),
        'slug' => RoleResource::getSlug(),
    ];
}

it('answers Filament\'s own defaults and the package\'s two words while no option is set, whatever the role model is called', function (): void {
    // Filament would make "sub role" of the class name.
    app(PermissionRegistrar::class)->setRoleClass(SubRole::class);
    finProtectorOpensRolesOn('admin');

    expect(finProtectorScreenAnswers())->toBe([
        'label' => 'Roles',
        'icon' => Resource::getNavigationIcon(),
        'group' => null,
        'sort' => null,
        'model' => 'role',
        'plural' => 'roles',
        'cluster' => null,
        'slug' => 'roles',
    ]);
});

it('reads each of the two words from the translation file, the plural not made out of the singular', function (): void {
    finProtectorOpensRolesOn('admin');

    // Read once so the file is loaded, then two of its lines are replaced as a host's own translation would.
    __('fin-protector::roles.model.label');
    app('translator')->addLines([
        'roles.model.label' => 'Rolle',
        'roles.model.plural_label' => 'Rollen',
    ], app()->getLocale(), 'fin-protector');

    expect(RoleResource::getModelLabel())->toBe('Rolle')
        ->and(RoleResource::getPluralModelLabel())->toBe('Rollen');
});

it('answers what the plugin of the current panel was given, and nothing of another panel\'s', function (): void {
    finProtectorOpensRolesOn('styled');

    expect(finProtectorScreenAnswers())->toBe([
        'label' => 'Staff ranks',
        'icon' => 'heroicon-o-key',
        'group' => 'Access',
        'sort' => 7,
        'model' => 'rank',
        'plural' => 'ranks',
        'cluster' => null,
        'slug' => 'ranks',
    ]);

    finProtectorOpensRolesOn('clustered');

    expect(finProtectorScreenAnswers())->toBe([
        'label' => 'Roles',
        'icon' => Resource::getNavigationIcon(),
        'group' => null,
        'sort' => null,
        'model' => 'role',
        'plural' => 'roles',
        'cluster' => AccessCluster::class,
        'slug' => 'roles',
    ]);
});

it('takes a closure for the texts, the icon, the group and the sort', function (): void {
    finProtectorOpensRolesOn('admin');

    FinProtectorPlugin::on()
        ->navigationLabel(fn (): string => 'Late label')
        ->navigationIcon(fn (): string => 'heroicon-o-clock')
        ->navigationGroup(fn (): string => 'Late group')
        ->navigationSort(fn (): int => 3)
        ->modelLabel(fn (): string => 'late role')
        ->pluralModelLabel(fn (): string => 'late roles');

    expect(array_slice(finProtectorScreenAnswers(), 0, 6))->toBe([
        'label' => 'Late label',
        'icon' => 'heroicon-o-clock',
        'group' => 'Late group',
        'sort' => 3,
        'model' => 'late role',
        'plural' => 'late roles',
    ]);
});

it('names the screen in the navigation after the plural model label when no navigation label is set', function (): void {
    finProtectorOpensRolesOn('admin');

    FinProtectorPlugin::on()->pluralModelLabel('ranks');

    expect((string) RoleResource::getNavigationLabel())->toBe('Ranks');
});

it('labels the registry\'s row on each panel with that panel\'s words', function (): void {
    $labels = [];

    foreach (app(PermissionRegistry::class)->entities() as $entry) {
        if (is_a($entry->entity->class, RoleResource::class, true)) {
            $labels[$entry->entity->panel] = $entry->label;
        }
    }

    expect($labels)->toBe(['admin' => 'Roles', 'styled' => 'Ranks', 'clustered' => 'Roles', 'narrow' => 'Roles', 'wrong' => 'Roles']);
});

it('serves the screen under the slug each panel\'s plugin names', function (): void {
    $admin = finProtectorOpensRolesOn('admin');
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    expect(RoleResource::getUrl('index', panel: 'admin'))->toEndWith('/admin/roles')
        ->and(RoleResource::getUrl('index', panel: 'styled'))->toEndWith('/styled/ranks')
        ->and(RoleResource::getUrl('edit', ['record' => $role], panel: 'styled'))->toEndWith('/styled/ranks/'.$role->getKey().'/edit');

    $this->actingAs($admin)->get('/styled/ranks')->assertOk();
    $this->actingAs($admin)->get('/styled/ranks/'.$role->getKey().'/edit')->assertOk();
    $this->actingAs($admin)->get('/styled/roles')->assertNotFound();
    $this->actingAs($admin)->get('/admin/roles')->assertOk();
    $this->actingAs($admin)->get('/admin/ranks')->assertNotFound();
});

it('refuses a slug with nothing in it when the plugin is set up, and takes one with a slash', function (string $slug): void {
    expect(FinProtectorPlugin::make()->slug('access/roles')->getSlug())->toBe('access/roles')
        ->and(FinProtectorPlugin::make()->slug(null)->getSlug())->toBeNull()
        // An empty slug would put the list at the panel's root, and read every one-part address of the panel as a role's key.
        ->and(fn () => FinProtectorPlugin::make()->slug($slug))->toThrow(InvalidArgumentException::class, 'The slug of the roles screen is empty');
})->with(['empty' => [''], 'a slash' => ['/'], 'spaces' => ['  ']]);

it('puts the screen into the cluster a panel\'s plugin names, on that panel only', function (): void {
    $admin = finProtectorOpensRolesOn('admin');

    // Asked from another panel, which is how a link across panels is made.
    expect(RoleResource::getUrl('index', panel: 'clustered'))->toEndWith('/clustered/access/roles')
        ->and(RoleResource::getUrl('create', panel: 'clustered'))->toEndWith('/clustered/access/roles/create')
        ->and(filament()->getPanel('clustered')->getClusteredComponents(AccessCluster::class))->toBe([RoleResource::class])
        ->and(filament()->getPanel('admin')->getClusteredComponents(AccessCluster::class))->toBe([]);

    $this->actingAs($admin)->get('/clustered/access/roles')->assertOk();
    $this->actingAs($admin)->get('/clustered/roles')->assertNotFound();
    $this->actingAs($admin)->get('/admin/roles')->assertOk();

    finProtectorOpensRolesOn('clustered');

    // And from the clustered panel, a link to a panel without the cluster has none.
    expect(RoleResource::getUrl('index', panel: 'admin'))->toEndWith('/admin/roles')
        ->and(RoleResource::getUrl('index'))->toEndWith('/clustered/access/roles')
        ->and(ListRoles::getCluster())->toBe(AccessCluster::class);
});

it('uses the host\'s own class on the panel whose plugin names it, and the package\'s everywhere else', function (): void {
    finProtectorOpensRolesOn('narrow');

    expect(FinProtectorPlugin::roleResourceClass())->toBe(NarrowRoleResource::class)
        ->and(filament()->getPanel('narrow')->getResources())->toBe([NarrowRoleResource::class])
        ->and([ListRoles::getResource(), CreateRole::getResource(), ViewRole::getResource(), EditRole::getResource()])->toBe(array_fill(0, 4, NarrowRoleResource::class))
        ->and(FinProtectorPlugin::roleResourceClass(filament()->getPanel('admin')))->toBe(RoleResource::class)
        // The host's class has the row and the six keys of the package's, with no declaration of its own.
        ->and(NarrowRoleResource::permissionKeys())->toBe(RoleResource::permissionKeys())
        ->and(NarrowRoleResource::permissionKeys())->toHaveCount(6);

    finProtectorOpensRolesOn('admin');

    expect(FinProtectorPlugin::roleResourceClass())->toBe(RoleResource::class)
        ->and(ListRoles::getResource())->toBe(RoleResource::class);
});

it('narrows the list, the pages, the guard column and the actions when the host narrows the one query', function (): void {
    $admin = finProtectorOpensRolesOn('narrow');
    $editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    // The one role of another guard is the hidden one.
    $hidden = Role::create(['name' => 'super_admin', 'guard_name' => 'backoffice']);

    $this->actingAs($admin)->get('/narrow/roles/'.$editor->getKey())->assertOk();
    $this->actingAs($admin)->get('/narrow/roles/'.$editor->getKey().'/edit')->assertOk();
    $this->actingAs($admin)->get('/narrow/roles/'.$hidden->getKey())->assertNotFound();
    $this->actingAs($admin)->get('/narrow/roles/'.$hidden->getKey().'/edit')->assertNotFound();

    $list = Livewire::test(ListRoles::class)
        ->assertCanSeeTableRecords([$editor])
        ->assertCanNotSeeTableRecords([$hidden])
        ->assertTableColumnHidden('guard_name');

    // The host's own way of counting is the one asked, for the list and for the confirmation.
    expect($list->instance()->getTableRecords()->first()->getAttribute('counted_by_host'))->toBe(1)
        ->and((string) Livewire::test(ListRoles::class)->mountTableAction('delete', $editor)->instance()->getMountedAction()->getModalDescription())->toBe('7 users hold this role and lose it when it is deleted.');

    // A call for the hidden role, as a forged request makes it, finds no record.
    Livewire::test(ListRoles::class)->call('mountAction', 'delete', [], ['table' => true, 'recordKey' => (string) $hidden->getKey()])->call('callMountedAction');
    Livewire::test(ListRoles::class)->call('mountAction', 'replicate', [], ['table' => true, 'recordKey' => (string) $hidden->getKey()])->set('mountedActions.0.data.name', 'copy')->call('callMountedAction');

    expect(Role::query()->orderBy('id')->pluck('name')->all())->toBe(['editor', 'super_admin']);
});

it('still refuses the name of a role the host\'s list hides, by validation', function (): void {
    finProtectorOpensRolesOn('narrow');
    Role::create(['name' => 'super_admin', 'guard_name' => 'web']);

    Livewire::test(CreateRole::class)->fillForm(['name' => 'super_admin'])->call('create')->assertHasFormErrors(['name' => 'unique']);

    expect(Role::query()->count())->toBe(1);
});

it('checks the keys of the class in force when the shipped policy is on', function (): void {
    config()->set('fin-protector.overrides', [NarrowRoleResource::class => ['keys' => ['viewAny' => 'ranks.list']]]);

    $holder = fn (string $key): User => tap(User::create(['name' => 'U', 'email' => 'u'.uniqid().'@example.test']))->givePermissionTo(Permission::findOrCreate($key, 'web'));
    $renamed = $holder('ranks.list');
    $default = $holder('laravel-permission.role.viewAny');

    $this->actingAs($renamed)->get('/narrow/roles')->assertOk();

    expect(Gate::getPolicyFor(Role::class))->toBeInstanceOf(RolePolicy::class)
        ->and(NarrowRoleResource::permissionKeys()['viewAny'])->toBe('ranks.list')
        ->and(RoleResource::permissionKeys()['viewAny'])->toBe('laravel-permission.role.viewAny');

    $this->actingAs($default)->get('/narrow/roles')->assertForbidden();
});

it('answers a role check made outside any panel with the package\'s own keys when no panel is the default', function (?string $held, bool $allowed): void {
    // A panel request puts the shipped policy on.
    $this->usesPanel('narrow');
    $user = User::create(['name' => 'U', 'email' => 'u'.uniqid().'@example.test']);

    if ($held !== null) {
        $user->givePermissionTo(Permission::findOrCreate($held, 'web'));
    }

    // The check then comes from a plain route, a job or a command, in an app whose panels are none of them default.
    Filament::setCurrentPanel(null);

    foreach (Filament::getPanels() as $panel) {
        $panel->default(false);
    }

    app(PanelRegistry::class)->defaultPanel = null;

    expect(Gate::getPolicyFor(Role::class))->toBeInstanceOf(RolePolicy::class)
        ->and(fn () => Filament::getDefaultPanel())->toThrow(NoDefaultPanelSetException::class)
        ->and(Gate::forUser($user)->allows('viewAny', Role::class))->toBe($allowed);
})->with([
    'without the key' => [null, false],
    'holding the package\'s key' => ['laravel-permission.role.viewAny', true],
]);

it('does not use a class that does not extend the package\'s, and reports its name', function (): void {
    finProtectorOpensRolesOn('wrong');

    expect(FinProtectorPlugin::on()->getRoleResource())->toBe(ThingResource::class)
        ->and(FinProtectorPlugin::roleResourceClass())->toBe(RoleResource::class)
        ->and(filament()->getPanel('wrong')->getResources())->toBe([RoleResource::class])
        ->and(finProtectorFindings(finProtectorDiscover(), ThingResource::class))->toBe([
            [FindingType::InvalidValue, ['layer' => 'plugin', 'plugin' => 'fin-protector', 'field' => 'roleResource', 'expected' => 'a class that extends '.RoleResource::class], 'wrong'],
        ])
        // The host's class that does extend it is no finding.
        ->and(finProtectorFindings(finProtectorDiscover(), NarrowRoleResource::class))->toBe([]);

    Livewire::test(ListRoles::class)->assertOk();
});

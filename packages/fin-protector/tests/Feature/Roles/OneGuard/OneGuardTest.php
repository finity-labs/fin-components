<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Resources\Roles\Pages\CreateRole;
use FinityLabs\FinProtector\Resources\Roles\Schemas\RoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Guard;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->usesPanel('solo', $user = User::create(['name' => 'Admin', 'email' => 'admin@example.test']));

    // Filament's own auth middleware makes the panel's guard the app's default for the request, and spatie
    // then picks that guard by itself. A panel that runs another auth middleware keeps the app's default,
    // which is the case these tests are in: signed in on both guards, the default left at web.
    auth()->guard('web')->setUser($user);
    config()->set('auth.defaults.guard', 'web');
});

it('has one guard among the panels, and it is not the guard spatie falls back to', function (): void {
    expect(RoleForm::guards())->toBe(['backoffice'])
        ->and(Guard::getDefaultName(Role::class))->toBe('web');
});

it('shows no guard field with one guard, and gives a new role the panel\'s guard', function (): void {
    $page = Livewire::test(CreateRole::class)->assertFormFieldHidden('guard_name');

    expect($page->instance()->form->getFlatFields(withHidden: true)['permissions']->getGuard())->toBe('backoffice');

    $page->fillForm(['name' => 'agent'])->call('create')->assertHasNoFormErrors();

    expect(Role::query()->where('name', 'agent')->sole()->guard_name)->toBe('backoffice');
});

it('takes no guard from a request while the form has no guard field', function (): void {
    Livewire::test(CreateRole::class)->fillForm(['name' => 'agent'])->set('data.guard_name', 'web')->call('create')->assertHasNoFormErrors();

    expect(Role::query()->where('name', 'agent')->sole()->guard_name)->toBe('backoffice');
});

it('checks the name and draws the editor for the panel\'s guard, whatever guard a request puts into the hidden field', function (): void {
    Role::create(['name' => 'agent', 'guard_name' => 'backoffice']);

    $page = Livewire::test(CreateRole::class)->fillForm(['name' => 'agent'])->set('data.guard_name', 'web');

    $page->call('create')->assertHasFormErrors(['name' => 'unique']);

    expect($page->instance()->form->getFlatFields(withHidden: true)['permissions']->getGuard())->toBe('backoffice')
        ->and(Role::query()->get()->map(fn (Role $role): string => $role->name.'@'.$role->guard_name)->all())->toBe(['agent@backoffice']);
});

it('keeps the ticks already made when a request puts another guard into the hidden field', function (): void {
    $key = app(PermissionTree::class)->offered('backoffice')[0];

    // The one-guard harness offers web nothing, so a tick checked against web's keys would be gone.
    expect(app(PermissionTree::class)->offered('web'))->toBe([]);

    Livewire::test(CreateRole::class)->fillForm(['name' => 'agent', 'permissions' => [$key]])->set('data.guard_name', 'web')->call('create')->assertHasNoFormErrors();

    $role = Role::query()->where('name', 'agent')->sole();

    expect($role->guard_name)->toBe('backoffice')
        ->and($role->permissions()->pluck('name')->all())->toBe([$key]);
});

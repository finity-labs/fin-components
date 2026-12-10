<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Resources\ResourceConfiguration;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('runs the permission migration and gives a role a permission', function (): void {
    $permission = Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $role->givePermissionTo($permission);

    $user = User::create(['name' => 'Probe', 'email' => 'probe@example.com']);
    $user->assignRole($role);

    expect($role->fresh()->hasPermissionTo('thing.view'))->toBeTrue()
        ->and($role->permissions()->pluck('name')->all())->toBe(['thing.view'])
        ->and($user->fresh()->can('thing.view'))->toBeTrue();
});

it('renders a panel page over HTTP', function (): void {
    $this->actingAs(User::create(['name' => 'Probe', 'email' => 'probe@example.com']))
        ->get('/admin')
        ->assertOk();
});

it('renders a panel page through Livewire', function (): void {
    $this->usesPanel('admin', User::create(['name' => 'Probe', 'email' => 'probe@example.com']));

    Livewire::test(Dashboard::class)->assertOk();
});

it('registers a resource configuration on the panel', function (): void {
    $panel = Filament::getPanel('admin');

    $configuration = $panel->getResourceConfiguration(ThingResource::class, 'archive');

    expect($configuration)->toBeInstanceOf(ResourceConfiguration::class)
        ->and($configuration->getResource())->toBe(ThingResource::class)
        ->and($configuration->getKey())->toBe('archive')
        ->and($panel->getResourceConfigurations())->toHaveCount(1)
        ->and($panel->getResources())->not->toContain(ThingResource::class);
});

it('serves the configured resource on its own slug', function (): void {
    $this->actingAs(User::create(['name' => 'Probe', 'email' => 'probe@example.com']))
        ->get('/admin/things/archive')
        ->assertOk();
});

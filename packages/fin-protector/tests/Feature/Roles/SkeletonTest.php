<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Resources\Roles\Pages\CreateRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\ListRoles;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\SubRole;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// The screen is closed without a policy on the role model. These tests are not about access.
beforeEach(function (): void {
    Gate::policy(Role::class, OpenRolePolicy::class);
});

it('puts the roles resource on the panel that carries the plugin, and on no other', function (): void {
    expect(filament()->getPanel('admin')->getResources())->toContain(RoleResource::class)
        ->and(filament()->getPanel('staff')->getResources())->not->toContain(RoleResource::class)
        ->and(RoleResource::getUrl('index', panel: 'admin'))->toEndWith('/admin/roles');
});

it('lists, creates, views and edits a role on the model spatie is configured with', function (): void {
    $this->usesPanel('admin', User::create(['name' => 'A', 'email' => 'a@example.test']));
    $roleClass = app(PermissionRegistrar::class)->getRoleClass();
    $role = $roleClass::create(['name' => 'editor', 'guard_name' => 'web']);

    Livewire::test(ListRoles::class)->assertOk()->assertCanSeeTableRecords([$role]);
    Livewire::test(ViewRole::class, ['record' => $role->getKey()])->assertOk();
    Livewire::test(EditRole::class, ['record' => $role->getKey()])->assertOk()->fillForm(['name' => 'writer'])->set('data.permissions', ['post.view'])->call('save')->assertHasNoFormErrors();
    Livewire::test(CreateRole::class)->fillForm(['name' => 'author'])->call('create')->assertHasNoFormErrors();

    expect(RoleResource::getModel())->toBe($roleClass)
        ->and($roleClass::query()->orderBy('id')->pluck('name')->all())->toBe(['writer', 'author'])
        // The form carries the package's own field, and a save writes what it ticked.
        ->and($role->fresh()->permissions->pluck('name')->all())->toBe(['post.view']);
});

it('gives the roles row its six keys under the package prefix of the role model', function (): void {
    $keys = [];

    foreach (FinProtector::entities() as $entry) {
        if ($entry->entity->class === RoleResource::class) {
            $keys = $entry->keys;
        }
    }

    expect($keys)->toBe([
        'viewAny' => 'laravel-permission.role.viewAny',
        'view' => 'laravel-permission.role.view',
        'create' => 'laravel-permission.role.create',
        'update' => 'laravel-permission.role.update',
        'delete' => 'laravel-permission.role.delete',
        'replicate' => 'laravel-permission.role.replicate',
    ]);
});

it('reads the role model from spatie\'s registrar and titles a record by its name', function (): void {
    app(PermissionRegistrar::class)->setRoleClass(SubRole::class);
    $this->usesPanel('admin', User::create(['name' => 'A', 'email' => 'a@example.test']));
    $role = SubRole::create(['name' => 'editor', 'guard_name' => 'web']);

    expect(RoleResource::getModel())->toBe(SubRole::class)
        ->and(RoleResource::getRecordTitle($role))->toBe('editor');

    Livewire::test(ListRoles::class)->assertCanSeeTableRecords([$role]);
    Livewire::test(EditRole::class, ['record' => $role->getKey()])->assertOk();
});

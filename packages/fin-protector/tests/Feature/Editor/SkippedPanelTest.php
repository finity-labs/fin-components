<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('shows what a role holds from a skipped panel as unlisted, offers no box for it, and a save leaves it with the role', function (): void {
    $everything = app(PermissionTree::class)->offered('web');

    config()->set('fin-protector.exclude_panels', ['staff']);
    FinProtector::forget();

    $offered = app(PermissionTree::class)->offered('web');
    $skipped = array_values(array_diff($everything, $offered));

    expect($skipped)->not->toBe([])->and(array_values(array_diff($offered, $everything)))->toBe([]);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate($skipped[0], 'web'), Permission::findOrCreate($offered[0], 'web'));

    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.test']));

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()]);
    $field = $page->instance()->form->getFlatFields()['permissions'];

    expect($field->getUnlistedNames())->toBe([$skipped[0]])
        ->and($field->getState())->toBe([$offered[0]]);

    $page->set('data.permissions', [])->call('save')->assertHasNoErrors();

    expect(DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'permission_id')->where('role_id', $role->getKey())->pluck('name')->all())->toBe([$skipped[0]]);
});

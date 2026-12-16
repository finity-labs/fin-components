<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Resources\Roles\Pages\CreateRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Resources\Roles\Schemas\RoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test']);
    $this->usesPanel('admin', $this->admin);
    $tree = app(PermissionTree::class);
    $this->webOnly = array_values(array_diff($tree->offered('web'), $tree->offered('backoffice')));
    $this->officeOnly = array_values(array_diff($tree->offered('backoffice'), $tree->offered('web')));
});

it('has keys that only one of the two guards is offered, or the tests below prove nothing', function (): void {
    expect($this->webOnly)->not->toBe([])->and($this->officeOnly)->not->toBe([])->and(RoleForm::guards())->toBe(['web', 'backoffice']);
});

it('requires a name of 255 characters at most that is free on the guard', function (): void {
    Role::create(['name' => 'editor', 'guard_name' => 'web']);
    Role::create(['name' => 'agent', 'guard_name' => 'backoffice']);

    Livewire::test(CreateRole::class)->fillForm(['name' => ''])->call('create')->assertHasFormErrors(['name' => 'required']);
    Livewire::test(CreateRole::class)->fillForm(['name' => str_repeat('a', 256)])->call('create')->assertHasFormErrors(['name' => 'max']);
    Livewire::test(CreateRole::class)->fillForm(['name' => 'editor'])->call('create')->assertHasFormErrors(['name' => 'unique']);
    Livewire::test(CreateRole::class)->fillForm(['name' => 'agent'])->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateRole::class)->fillForm(['name' => 'editor', 'guard_name' => 'backoffice'])->call('create')->assertHasNoFormErrors();

    expect(Role::query()->orderBy('id')->get()->map(fn (Role $role): string => $role->name.'@'.$role->guard_name)->all())
        ->toBe(['editor@web', 'agent@backoffice', 'agent@web', 'editor@backoffice']);
});

it('refuses a name that a role outside the list already has', function (): void {
    // A host that hides a role from its lists. The database's index is on the whole table, so the rule looks there too.
    Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
    Role::addGlobalScope('hidden', fn ($query) => $query->where('name', '!=', 'super_admin'));

    try {
        expect(Role::query()->count())->toBe(0);

        Livewire::test(CreateRole::class)->fillForm(['name' => 'super_admin'])->call('create')->assertHasFormErrors(['name' => 'unique']);
    } finally {
        Role::clearBootedModels();
    }
});

it('lets a role keep its own name and refuses another role\'s', function (): void {
    $editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    Role::create(['name' => 'writer', 'guard_name' => 'web']);

    Livewire::test(EditRole::class, ['record' => $editor->getKey()])->call('save')->assertHasNoFormErrors();
    Livewire::test(EditRole::class, ['record' => $editor->getKey()])->fillForm(['name' => 'writer'])->call('save')->assertHasFormErrors(['name' => 'unique']);
});

it('keeps a role\'s ticks on its edit page when a request puts another guard into the hidden field', function (): void {
    $editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $editor->givePermissionTo(Permission::create(['name' => $this->webOnly[0], 'guard_name' => 'web']));

    Livewire::test(EditRole::class, ['record' => $editor->getKey()])->assertFormFieldHidden('guard_name')->set('data.guard_name', 'backoffice')->call('save')->assertHasNoFormErrors();

    expect($editor->refresh()->guard_name)->toBe('web')
        ->and($editor->permissions()->pluck('name')->all())->toBe([$this->webOnly[0]]);
});

it('offers the guards of the panels on create, preset to this panel\'s, and redraws the editor for the chosen one', function (): void {
    $page = Livewire::test(CreateRole::class)->assertFormFieldVisible('guard_name')->assertFormSet(['guard_name' => 'web']);
    $field = fn () => $page->instance()->form->getFlatFields()['permissions'];

    expect($field()->getGuard())->toBe('web')
        ->and($field()->getOfferedKeys())->toContain($this->webOnly[0])->not->toContain($this->officeOnly[0]);

    $page->fillForm(['name' => 'agent', 'permissions' => [$this->webOnly[0]]]);
    $page->fillForm(['guard_name' => 'backoffice']);

    expect($field()->getGuard())->toBe('backoffice')
        ->and($field()->getOfferedKeys())->toContain($this->officeOnly[0])->not->toContain($this->webOnly[0])
        ->and($page->get('data.permissions'))->toBe([]);

    $page->fillForm(['permissions' => [$this->officeOnly[0]]])->call('create')->assertHasNoFormErrors();

    $role = Role::query()->where('name', 'agent')->sole();

    expect($role->guard_name)->toBe('backoffice')
        ->and($role->permissions()->get()->map(fn (Permission $row): string => $row->name.'@'.$row->guard_name)->all())->toBe([$this->officeOnly[0].'@backoffice'])
        ->and(Permission::query()->where('name', $this->webOnly[0])->exists())->toBeFalse();
});

it('gives a new role the guard of the panel it is created in', function (): void {
    $this->usesPanel('office', $this->admin);

    Livewire::test(CreateRole::class)->assertFormSet(['guard_name' => 'backoffice'])->fillForm(['name' => 'agent'])->call('create')->assertHasNoFormErrors();

    expect(Role::query()->where('name', 'agent')->sole()->guard_name)->toBe('backoffice');
});

it('refuses a guard that is no panel\'s', function (): void {
    Livewire::test(CreateRole::class)->fillForm(['name' => 'agent'])->set('data.guard_name', 'ghost')->call('create')->assertHasFormErrors(['guard_name']);

    expect(Role::query()->count())->toBe(0);
});

it('refuses a guard that is not offered with a message, also for a name this panel\'s guard has taken, and writes nothing', function (): void {
    Role::create(['name' => 'editor', 'guard_name' => 'web']);

    Livewire::test(CreateRole::class)->fillForm(['name' => 'editor'])->set('data.guard_name', 'ghost')->call('create')->assertHasFormErrors(['guard_name' => 'in']);

    expect(Role::query()->get()->map(fn (Role $role): string => $role->name.'@'.$role->guard_name)->all())->toBe(['editor@web']);
});

it('has no guard field on the edit page, and a posted guard changes nothing', function (): void {
    $editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    Livewire::test(EditRole::class, ['record' => $editor->getKey()])
        ->assertFormFieldHidden('guard_name')
        ->set('data.guard_name', 'backoffice')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($editor->fresh()->guard_name)->toBe('web');
});

it('draws the edit page for the role\'s own guard, whatever panel it is opened in', function (): void {
    $agent = Role::create(['name' => 'agent', 'guard_name' => 'backoffice']);
    $page = Livewire::test(EditRole::class, ['record' => $agent->getKey()]);

    expect($page->instance()->form->getFlatFields()['permissions']->getGuard())->toBe('backoffice');
});

it('opens a role read-only on the view page', function (): void {
    $editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $editor->givePermissionTo(Permission::findOrCreate($this->webOnly[0], 'web'));

    $page = Livewire::test(ViewRole::class, ['record' => $editor->getKey()])->assertOk();
    $fields = $page->instance()->form->getFlatFields(withHidden: true);

    expect($fields['permissions']->isDisabled())->toBeTrue()
        ->and($fields['name']->isDisabled())->toBeTrue()
        ->and($page->get('data.permissions'))->toBe([$this->webOnly[0]]);
});

it('takes the labels of its fields from the translation file', function (): void {
    $fields = Livewire::test(CreateRole::class)->instance()->form->getFlatFields(withHidden: true);

    expect($fields['name']->getLabel())->toBe(__('fin-protector::roles.form.name'))->toBe('Name')
        ->and($fields['guard_name']->getLabel())->toBe(__('fin-protector::roles.form.guard'))->toBe('Guard');
});

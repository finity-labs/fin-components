<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Resources\Roles\Pages\CreateRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\ListRoles;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Teams\TeamRoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages\EditUser;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

// The app has spatie's teams on, and its tables have their team columns.
beforeEach(function (): void {
    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test']);
    $this->key = app(PermissionTree::class)->offered('web')[0];

    setPermissionsTeamId(2);
    $this->other = Role::create(['name' => 'other', 'guard_name' => 'web']);
    setPermissionsTeamId(1);
    $this->editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);
});

it('refuses while spatie\'s teams are on: its item stays, the list says why, and nothing else opens', function (): void {
    $this->actingAs($this->admin)->get('/admin/roles')->assertOk();
    $this->actingAs($this->admin)->get('/admin/roles/create')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/roles/'.$this->editor->getKey())->assertNotFound();
    $this->actingAs($this->admin)->get('/admin/roles/'.$this->editor->getKey().'/edit')->assertNotFound();

    $this->usesPanel('admin', $this->admin);

    $items = [];

    foreach (filament()->getNavigation() as $group) {
        foreach ($group->getItems() as $item) {
            $items[] = (string) $item->getUrl();
        }
    }

    $list = Livewire::test(ListRoles::class)->assertOk()->assertCountTableRecords(0)->assertActionHidden('create');
    $table = $list->instance()->getTable();

    expect(array_values(array_filter($items, fn (string $url): bool => str_ends_with($url, '/admin/roles'))))->toHaveCount(1)
        ->and((string) $table->getEmptyStateHeading())->toBe('Roles per team are not supported yet')
        ->and((string) $table->getEmptyStateDescription())->toBe('This app has the teams feature of spatie/laravel-permission switched on. This screen does not handle roles per team yet, so it lists nothing and changes nothing.')
        ->and(RoleResource::refusesTeams())->toBeTrue()
        ->and(RoleResource::canViewAny())->toBeTrue()
        ->and([RoleResource::canCreate(), RoleResource::canView($this->editor), RoleResource::canEdit($this->editor), RoleResource::canDelete($this->editor), RoleResource::canReplicate($this->editor)])->toBe([false, false, false, false, false])
        ->and(RoleResource::getEloquentQuery()->count())->toBe(0)
        ->and(Role::query()->count())->toBe(2);
});

it('keeps the permission field working on a host\'s own form while the screen refuses', function (): void {
    $this->usesPanel('roles', $this->admin);

    Livewire::test(EditRoleForm::class, ['record' => $this->editor->getKey()])->set('data.permissions', [$this->key])->call('save')->assertHasNoErrors();

    expect(DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'permission_id')->where('role_id', $this->editor->getKey())->pluck('name')->all())->toBe([$this->key]);
});

it('lets a host run roles per team through its own class, which switches the refusal off and narrows the one query', function (): void {
    $this->actingAs($this->admin)->get('/teamed/roles/'.$this->editor->getKey().'/edit')->assertOk();
    $this->actingAs($this->admin)->get('/teamed/roles/'.$this->other->getKey().'/edit')->assertNotFound();
    $this->actingAs($this->admin)->get('/teamed/roles/create')->assertOk();

    $this->usesPanel('teamed', $this->admin);

    expect(FinProtectorPlugin::roleResourceClass())->toBe(TeamRoleResource::class)
        ->and(TeamRoleResource::refusesTeams())->toBeFalse();

    $list = Livewire::test(ListRoles::class)->assertCanSeeTableRecords([$this->editor])->assertCanNotSeeTableRecords([$this->other])->assertActionVisible('create');

    // The list's own words when it is empty are Filament's again.
    expect((string) $list->instance()->getTable()->getEmptyStateHeading())->not->toBe('Roles per team are not supported yet');

    $team = (string) config('permission.column_names.team_foreign_key');

    // The third thing such a host does itself. The create page saves the model, and spatie gives a role its team only in its own static create().
    Role::creating(function (Role $role) use ($team): void {
        $role->setAttribute($team, getPermissionsTeamId());
    });

    Livewire::test(CreateRole::class)->fillForm(['name' => 'writer', 'permissions' => [$this->key]])->call('create')->assertHasNoFormErrors();
    Livewire::test(EditRole::class, ['record' => $this->editor->getKey()])->fillForm(['name' => 'renamed'])->call('save')->assertHasNoFormErrors();

    expect(DB::table('roles')->orderBy('id')->get()->map(fn (object $row): string => $row->name.'@'.$row->{$team})->all())->toBe(['other@2', 'renamed@1', 'writer@1'])
        ->and(Role::query()->where('name', 'writer')->sole()->permissions()->pluck('name')->all())->toBe([$this->key]);
});

it('disables the role select with its reason while the screen refuses, offers nothing and changes nothing', function (): void {
    $person = User::create(['name' => 'Person', 'email' => 'person@example.test']);
    $person->assignRole($this->editor);

    $this->usesPanel('people', $this->admin);

    $page = Livewire::test(EditUser::class, ['record' => $person->getKey()]);
    $select = $page->instance()->form->getFlatFields(withHidden: true)['roles'];

    expect($select->isDisabled())->toBeTrue()
        ->and((string) $select->getChildSchema($select::BELOW_CONTENT_SCHEMA_KEY)->getComponents()[0]->getContent())->toBe('Roles per team are not supported yet, so roles cannot be assigned here.')
        ->and($select->getOptions())->toBe([]);

    $page->set('data.name', 'Renamed')->set('data.roles', [])->call('save')->assertHasNoFormErrors();

    expect($person->refresh()->name)->toBe('Renamed')
        ->and(DB::table('model_has_roles')->where('model_id', $person->getKey())->pluck('role_id')->all())->toEqual([$this->editor->getKey()]);
});

it('assigns the roles of the current team where a host\'s own class handles teams', function (): void {
    $person = User::create(['name' => 'Person', 'email' => 'person@example.test']);
    $team = (string) config('permission.column_names.team_foreign_key');

    $this->usesPanel('teamed', $this->admin);

    $page = Livewire::test(EditUser::class, ['record' => $person->getKey()]);
    $select = $page->instance()->form->getFlatFields(withHidden: true)['roles'];

    expect($select->isDisabled())->toBeFalse()
        ->and($select->getChildSchema($select::BELOW_CONTENT_SCHEMA_KEY))->toBeNull()
        ->and($select->getOptions())->toBe([$this->editor->getKey() => 'editor']);

    $page->fillForm(['roles' => [$this->editor->getKey()]])->call('save')->assertHasNoFormErrors();

    expect(DB::table('model_has_roles')->where('model_id', $person->getKey())->get()->map(fn (object $row): string => $row->role_id.'@'.$row->{$team})->all())->toBe([$this->editor->getKey().'@1']);
});

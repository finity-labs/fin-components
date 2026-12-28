<?php

declare(strict_types=1);

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Actions\ViewAction;
use Filament\Schemas\Components\Callout;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Resources\Roles\Pages\CreateRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\ListRoles;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Resources\Roles\Schemas\RoleForm;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Teams\TeamRoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

const FIN_PROTECTOR_TAKEN_LINE = 'This is the name of the super admin role. Only a super admin can use it.';

/** The policy that says yes to everybody, to deleting for good and to restoring as well. */
final class FinProtectorOpenForceDeletePolicy extends OpenRolePolicy
{
    public function forceDelete(): bool
    {
        return true;
    }

    public function restore(): bool
    {
        return true;
    }
}

/** A host's create page that puts the name in once the form was checked. */
final class FinProtectorNamingCreateRole extends CreateRole
{
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...parent::mutateFormDataBeforeCreate($data), 'name' => 'super_admin'];
    }
}

/** A host's edit page that does the same. */
final class FinProtectorNamingEditRole extends EditRole
{
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return [...parent::mutateFormDataBeforeSave($data), 'name' => 'super_admin'];
    }
}

// Every role is under a policy that says yes to everybody. The role of the name is on the panel's guard, held by one user, and an ordinary role is on each guard.
beforeEach(function (): void {
    Gate::policy(Role::class, FinProtectorOpenForceDeletePolicy::class);
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $this->super = finProtectorRoleOfThree('super_admin', 'web');
    $this->writer = finProtectorRoleOfThree('writer', 'web');
    $this->agent = finProtectorRoleOfThree('agent', 'backoffice');

    $this->boss = User::create(['name' => 'Boss', 'email' => 'boss@example.test']);
    $this->boss->assignRole($this->super);
    $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test']);
});

afterEach(function (): void {
    app(PermissionRegistrar::class)->teams = false;
});

/**
 * A role with three permissions: two the editor offers on its guard, and one
 * it does not list.
 */
function finProtectorRoleOfThree(string $name, string $guard): Role
{
    $role = Role::create(['name' => $name, 'guard_name' => $guard]);

    foreach ([...array_slice(app(PermissionTree::class)->offered($guard), 0, 2), 'legacy.thing'] as $key) {
        $role->givePermissionTo(Permission::findOrCreate($key, $guard));
    }

    return $role;
}

/**
 * Every role with the permissions it holds, read from the tables.
 *
 * @return array<string, list<string>>
 */
function finProtectorRolesAsStored(): array
{
    $roles = [];

    foreach (DB::table('roles')->orderBy('id')->get() as $role) {
        $roles[$role->name.'@'.$role->guard_name] = DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('role_id', $role->id)
            ->orderBy('permissions.name')
            ->pluck('permissions.name')
            ->all();
    }

    return $roles;
}

/**
 * One of the three ways to a role of a name, on the second guard, where no
 * role of the reserved name is yet. Create and rename tick one permission.
 *
 * @param  class-string<CreateRole>  $create
 * @param  class-string<EditRole>  $edit
 */
function finProtectorTakesName(string $way, string|int $name, string $create = CreateRole::class, string $edit = EditRole::class): Testable
{
    $agent = test()->agent;
    $ticked = [app(PermissionTree::class)->offered('backoffice')[2]];

    return match ($way) {
        'create' => Livewire::test($create)->fillForm(['guard_name' => 'backoffice'])->fillForm(['name' => $name, 'permissions' => $ticked])->call('create'),
        'rename' => Livewire::test($edit, ['record' => $agent->getKey()])->fillForm(['name' => $name, 'permissions' => $ticked])->call('save'),
        'replicate' => Livewire::test(ListRoles::class)->callAction(TestAction::make(ReplicateAction::class)->table($agent), ['name' => $name]),
    };
}

/**
 * The field a way shows its error on. In a dialog that is another one.
 */
function finProtectorNameField(string $way): string
{
    return $way === 'replicate' ? 'mountedActions.0.data.name' : 'data.name';
}

/**
 * What the Permissions column of the list draws, counted over its rows: the
 * words, the figures and the bars.
 *
 * @return array{words: int, figures: int, bars: int}
 */
function finProtectorShares(Testable $list, string $words = 'Every permission'): array
{
    $html = $list->html();

    return [
        'words' => substr_count($html, $words),
        'figures' => (int) preg_match_all('~>\d+ / \d+</span>~', $html),
        'bars' => substr_count($html, '<span style="width: '),
    ];
}

/**
 * The notices a view page shows, as heading and description, and whether the
 * permissions are drawn below them.
 *
 * @return array{notices: list<array{0: string, 1: string}>, tree: bool}
 */
function finProtectorViewShows(Role $role): array
{
    $page = Livewire::test(ViewRole::class, ['record' => $role->getKey()])->assertOk();
    $notices = [];

    foreach ($page->instance()->getSchema('infolist')->getFlatComponents() as $component) {
        if ($component instanceof Callout) {
            $page->assertSee((string) $component->getHeading())->assertSee((string) $component->getDescription());
            $notices[] = [(string) $component->getHeading(), (string) $component->getDescription()];
        }
    }

    return ['notices' => $notices, 'tree' => str_contains($page->html(), 'data-fin-protector-tree')];
}

it('is locked for everybody while the config names it, on either guard and under a policy that says yes: only View and Replicate are left', function (string $who, string $guard): void {
    $role = $guard === 'web' ? $this->super : finProtectorRoleOfThree('super_admin', $guard);
    $key = (string) $role->getKey();
    $user = $this->{$who};
    $stored = finProtectorRolesAsStored();

    expect($stored['super_admin@'.$guard])->toHaveCount(3);

    $this->actingAs($user)->get('/admin/roles/'.$key.'/edit')->assertForbidden();
    $this->actingAs($user)->get('/admin/roles/'.$key)->assertOk();

    $this->usesPanel('admin', $user);

    $list = Livewire::test(ListRoles::class)
        ->assertActionVisible(TestAction::make(ViewAction::class)->table($role))
        ->assertActionVisible(TestAction::make(ReplicateAction::class)->table($role))
        ->assertActionHidden(TestAction::make(EditAction::class)->table($role))
        ->assertActionHidden(TestAction::make(DeleteAction::class)->table($role))
        // The row beside it has all four.
        ->assertActionVisible(TestAction::make(EditAction::class)->table($this->writer))
        ->assertActionVisible(TestAction::make(DeleteAction::class)->table($this->writer));

    Livewire::test(ViewRole::class, ['record' => $key])->assertActionHidden('edit')->assertActionVisible('replicate')->assertActionDoesNotExist('delete');

    expect(RoleResource::getGlobalSearchResultUrl($role))->toBe(RoleResource::getUrl('view', ['record' => $role]));

    // What a request can carry past the buttons.
    $list->call('mountAction', 'delete', [], ['table' => true, 'recordKey' => $key]);

    expect($list->instance()->mountedActions)->toBe([]);

    $list->call('callMountedAction');
    Livewire::test(EditRole::class, ['record' => $key])->assertForbidden();

    expect(finProtectorRolesAsStored())->toBe($stored)
        ->and(RoleResource::canForceDelete($role))->toBeFalse()
        ->and(RoleResource::canForceDelete($this->writer))->toBeTrue();

    // Pages that were opened before the config named the role.
    config()->set('fin-protector.super_admin.role', null);

    $edit = Livewire::test(EditRole::class, ['record' => $key])->assertOk()->fillForm(['name' => 'renamed', 'permissions' => []]);
    $dialogs = [
        Livewire::test(EditRole::class, ['record' => $key])->mountAction('delete')->assertActionMounted('delete'),
        Livewire::test(ListRoles::class)->mountAction(TestAction::make(DeleteAction::class)->table($role))->assertActionMounted(TestAction::make(DeleteAction::class)->table($role)),
    ];

    config()->set('fin-protector.super_admin.role', 'super_admin');

    $edit->call('save')->assertForbidden();

    foreach ($dialogs as $dialog) {
        $dialog->call('callMountedAction');
    }

    expect(finProtectorRolesAsStored())->toBe($stored);
})->with(['boss', 'admin'])->with(['web', 'backoffice']);

it('is not restored either while the config names it, by anybody and under a policy that says yes, where an app adds a button for it', function (string $who): void {
    $this->usesPanel('admin', $this->{$who});

    expect(RoleResource::canRestore($this->super))->toBeFalse()
        ->and(RoleResource::canRestore($this->writer))->toBeTrue();

    config()->set('fin-protector.super_admin.role', null);

    expect(RoleResource::canRestore($this->super))->toBeTrue();
})->with(['boss', 'admin']);

it('keeps the name for a super admin: for everybody else it is an error on the field before a role is saved', function (string $way): void {
    $this->usesPanel('admin', $this->admin);
    $stored = finProtectorRolesAsStored();
    $saves = 0;

    Role::saving(static function () use (&$saves): void {
        $saves++;
    });

    $page = finProtectorTakesName($way, 'super_admin')->assertNoRedirect();

    expect($page->errors()->toArray())->toBe([finProtectorNameField($way) => [FIN_PROTECTOR_TAKEN_LINE]])
        ->and($page->instance()->mountedActions)->toHaveCount($way === 'replicate' ? 1 : 0)
        // The form refused it, so the check after the save was never needed.
        ->and($saves)->toBe(0)
        ->and(finProtectorRolesAsStored())->toBe($stored);
})->with(['create', 'rename', 'replicate']);

it('takes the role back where the name comes in after the form was checked, by a page of the host\'s, by the action\'s data or by the role model', function (string $way, ?string $by = null): void {
    $this->usesPanel('admin', $this->admin);
    $stored = finProtectorRolesAsStored();
    $saved = 0;

    if ($by === 'the model') {
        Role::saving(static function (Role $role): void {
            $role->exists || $role->name = 'super_admin';
        });
    }

    Role::saved(static function (Role $role) use (&$saved): void {
        $saved += (int) SuperAdmin::isRole($role);
    });

    $takes = static fn (): Testable => finProtectorTakesName($way, 'ordinary', FinProtectorNamingCreateRole::class, FinProtectorNamingEditRole::class);

    $page = $by === 'the data'
        ? ReplicateAction::configureUsing(static fn (ReplicateAction $action): ReplicateAction => $action->mutateDataUsing(static fn (): array => ['name' => 'super_admin']), during: $takes)
        : $takes();

    $page->assertNoRedirect();

    expect($page->errors()->toArray())->toBe([finProtectorNameField($way) => [FIN_PROTECTOR_TAKEN_LINE]])
        ->and($page->instance()->mountedActions)->toHaveCount($way === 'replicate' ? 1 : 0)
        // A dialog is drawn as a part of the page, which travels beside its HTML.
        ->and($page->html().json_encode($page->effects))->toContain(FIN_PROTECTOR_TAKEN_LINE)
        // It was in the table under the name, and the transaction took it back.
        ->and($saved)->toBe(1)
        ->and(finProtectorRolesAsStored())->toBe($stored);
})->with([
    'a host\'s create page' => ['create'],
    'a host\'s edit page' => ['rename'],
    'the data of a copy' => ['replicate', 'the data'],
    'the model of a copy' => ['replicate', 'the model'],
]);

it('refuses a number in the request that would be stored as the name, where the role is named by one', function (string $way): void {
    config()->set('fin-protector.super_admin.role', '2027');
    $this->usesPanel('admin', $this->admin);
    $stored = finProtectorRolesAsStored();

    $page = finProtectorTakesName($way, 2027)->assertNoRedirect();

    // Filament 5.12.1 takes no number in a text field and says so. 5.12.5 takes one, and the check after the save refuses it.
    expect(array_keys($page->errors()->toArray()))->toBe([finProtectorNameField($way)])
        ->and(finProtectorRolesAsStored())->toBe($stored);
})->with(['create', 'rename', 'replicate']);

it('lets a super admin create the role, rename one to the name and copy one into it, and leads to a page they may open', function (string $way): void {
    $this->usesPanel('admin', $this->boss);

    $page = finProtectorTakesName($way, 'super_admin')->assertHasNoErrors();
    $role = Role::query()->where('name', 'super_admin')->where('guard_name', 'backoffice')->sole();
    $url = $way === 'replicate' ? RoleResource::getUrl('index') : RoleResource::getUrl('view', ['record' => $role]);

    $page->assertRedirect($url);
    $this->get($url)->assertOk();

    expect(finProtectorRolesAsStored()['super_admin@backoffice'])->toHaveCount($way === 'create' ? 1 : ($way === 'rename' ? 2 : 3));
})->with(['create', 'rename', 'replicate']);

it('leaves a name that is written another way to everybody', function (string $way): void {
    $this->usesPanel('admin', $this->admin);

    finProtectorTakesName($way, 'Super_Admin')->assertHasNoErrors();

    expect(finProtectorRolesAsStored())->toHaveKey('Super_Admin@backoffice')
        ->and(RoleResource::canEdit(Role::query()->where('guard_name', 'backoffice')->orderByDesc('id')->firstOrFail()))->toBeTrue();
})->with(['create', 'rename', 'replicate']);

it('gives a copy the rows the role holds and never what the name gives', function (): void {
    $this->usesPanel('admin', $this->admin);

    Livewire::test(ListRoles::class)->callAction(TestAction::make(ReplicateAction::class)->table($this->super), ['name' => 'copy'])->assertHasNoErrors();

    $stored = finProtectorRolesAsStored();
    $holder = User::create(['name' => 'Holder', 'email' => 'holder@example.test']);
    $holder->assignRole(Role::findByName('copy', 'web'));

    expect($stored['copy@web'])->toHaveCount(3)->toBe($stored['super_admin@web'])
        ->and(SuperAdmin::holds($holder))->toBeFalse()
        ->and($holder->can('nobody-defined'))->toBeFalse()
        ->and($this->boss->can('nobody-defined'))->toBeTrue();
});

it('is a role like any other while the config names none', function (): void {
    config()->set('fin-protector.super_admin.role', null);
    $this->usesPanel('admin', $this->admin);

    Livewire::test(ListRoles::class)
        ->assertActionVisible(TestAction::make(EditAction::class)->table($this->super))
        ->assertActionVisible(TestAction::make(DeleteAction::class)->table($this->super));

    finProtectorTakesName('create', 'super_admin')->assertHasNoErrors();
    Livewire::test(EditRole::class, ['record' => $this->super->getKey()])->fillForm(['name' => 'renamed'])->call('save')->assertHasNoErrors();
    Livewire::test(ListRoles::class)->callAction(TestAction::make(DeleteAction::class)->table($this->super))->assertHasNoErrors();

    expect(array_keys(finProtectorRolesAsStored()))->toBe(['writer@web', 'agent@backoffice', 'super_admin@backoffice']);
});

it('protects nothing with spatie\'s teams on, where the name gives nobody anything', function (): void {
    $this->usesPanel('admin', $this->admin);

    expect(TeamRoleResource::canEdit($this->super))->toBeFalse()
        ->and(TeamRoleResource::canDelete($this->super))->toBeFalse()
        ->and(fn () => RoleForm::assertNameIsFree($this->super, 'data.name'))->toThrow(ValidationException::class, FIN_PROTECTOR_TAKEN_LINE);

    app(PermissionRegistrar::class)->teams = true;

    RoleForm::assertNameIsFree($this->super, 'data.name');

    expect(TeamRoleResource::canEdit($this->super))->toBeTrue()
        ->and(TeamRoleResource::canDelete($this->super))->toBeTrue()
        // The package's own screen refuses everything with teams on, by its refusal from before.
        ->and(RoleResource::canEdit($this->super))->toBeFalse();
});

it('reads "Every permission" in the list in place of figures and bar, and every other row has both', function (): void {
    $this->usesPanel('admin', $this->admin);

    $list = Livewire::test(ListRoles::class)->searchTable('super_admin')->assertCanSeeTableRecords([$this->super])->assertCanNotSeeTableRecords([$this->writer]);

    expect(finProtectorShares($list))->toBe(['words' => 1, 'figures' => 0, 'bars' => 0]);

    $list->assertTableColumnVisible('users_count')->assertTableColumnStateSet('users_count', 1, $this->super);

    $list = Livewire::test(ListRoles::class)->searchTable('writer')->assertCanSeeTableRecords([$this->writer])->assertCanNotSeeTableRecords([$this->super]);

    expect(finProtectorShares($list))->toBe(['words' => 0, 'figures' => 1, 'bars' => 1]);

    // A name written another way is a role like the others, also where the database takes the two for one.
    $other = finProtectorRoleOfThree('Super_Admin', 'backoffice');

    expect(finProtectorShares(Livewire::test(ListRoles::class)))->toBe(['words' => 1, 'figures' => 3, 'bars' => 3])
        ->and(finProtectorViewShows($other))->toBe(['notices' => [], 'tree' => true]);
});

it('says so on its View page in one notice, with no boxes, and another role\'s page has the boxes and no notice', function (): void {
    $this->usesPanel('admin', $this->admin);

    expect(finProtectorViewShows($this->super))->toBe(['notices' => [[
        'This role has every permission.',
        'It is the super admin role named in config/fin-protector.php. While it is named there, it cannot be edited or deleted here.',
    ]], 'tree' => false])
        ->and(finProtectorViewShows($this->writer))->toBe(['notices' => [], 'tree' => true]);
});

it('shows the role as any other while the config names none', function (): void {
    config()->set('fin-protector.super_admin.role', null);
    $this->usesPanel('admin', $this->admin);

    expect(finProtectorShares(Livewire::test(ListRoles::class)))->toBe(['words' => 0, 'figures' => 3, 'bars' => 3])
        ->and(finProtectorViewShows($this->super))->toBe(['notices' => [], 'tree' => true]);
});

it('says both in the language of the panel', function (): void {
    app()->setLocale('hu');
    $this->usesPanel('admin', $this->admin);

    expect(finProtectorShares(Livewire::test(ListRoles::class), 'Minden jogosultság'))->toBe(['words' => 1, 'figures' => 2, 'bars' => 2])
        ->and(finProtectorViewShows($this->super))->toBe(['notices' => [[
            'Ez a szerepkör minden jogosultsággal rendelkezik.',
            'Ez a config/fin-protector.php fájlban megnevezett szuperadmin szerepkör. Amíg ott szerepel, itt nem szerkeszthető és nem törölhető.',
        ]], 'tree' => false]);
});

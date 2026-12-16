<?php

declare(strict_types=1);

use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Forms\Components\PermissionsField;
use FinityLabs\FinProtector\Roles\RolePermissionWriter;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\CreateRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com']);
    $this->usesPanel('roles', $this->admin);
});

function finProtectorRole(array $permissions = [], string $guard = 'web'): Role
{
    $role = Role::create(['name' => 'editor', 'guard_name' => $guard]);

    foreach ($permissions as $name) {
        $role->givePermissionTo(Permission::findOrCreate($name, $guard));
    }

    return $role;
}

function finProtectorHeld(Role $role): array
{
    $names = DB::table('role_has_permissions')
        ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
        ->where('role_id', $role->getKey())
        ->pluck('permissions.name')
        ->all();

    sort($names, SORT_STRING);

    return $names;
}

/**
 * How often the names a role holds were read from the table while $during ran.
 */
function finProtectorNameReads(Closure $during): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $during();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return count(array_filter($queries, fn (string $sql): bool => str_starts_with(str_replace(['"', '`'], '', $sql), 'select name, guard_name from permissions inner join role_has_permissions')));
}

it('loads what the role holds of what the editor offers, as a sorted list of strings', function (): void {
    $role = finProtectorRole(['thing.view', 'post.publish', 'legacy.export', 'order.viewAny']);

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->assertOk()
        ->assertSet('data.permissions', ['order.viewAny', 'post.publish', 'thing.view']);
});

it('saves a difference: gives what was ticked, takes what was unticked, and keeps what the editor never showed', function (): void {
    $role = finProtectorRole(['thing.view', 'post.publish', 'legacy.export']);

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['post.publish', 'thing.update'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('data.permissions', ['post.publish', 'thing.update']);

    expect(finProtectorHeld($role))->toBe(['legacy.export', 'post.publish', 'thing.update'])
        // Nothing is ever deleted: the row of the unticked key is still there.
        ->and(Permission::query()->where('name', 'thing.view')->exists())->toBeTrue();
});

it('creates the row of a ticked key that has none, on the role\'s guard, and no other row', function (): void {
    $role = finProtectorRole();

    expect(Permission::query()->count())->toBe(0);

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['thing.view', 'acme.export'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Permission::query()->orderBy('name')->get(['name', 'guard_name'])->map->only(['name', 'guard_name'])->all())->toBe([
        ['name' => 'acme.export', 'guard_name' => 'web'],
        ['name' => 'thing.view', 'guard_name' => 'web'],
    ]);
});

it('refuses a posted key the editor never offered, writes nothing and creates no row', function (mixed $posted): void {
    $role = finProtectorRole(['thing.view', 'legacy.export']);
    $rows = Permission::query()->count();

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.name', 'renamed')
        ->set('data.permissions', $posted)
        ->call('save')
        ->assertHasErrors(['data.permissions']);

    expect(finProtectorHeld($role))->toBe(['legacy.export', 'thing.view'])
        ->and(Permission::query()->count())->toBe($rows)
        ->and($role->fresh()->name)->toBe('editor');
})->with([
    'an invented key' => [['thing.view', 'invented.key']],
    'a real row the editor does not list' => [['legacy.export']],
    'a key of a panel on another guard' => [['shop.order-item.viewAny']],
    'a nested list' => [[['thing.view']]],
    'a map' => [['a' => 'thing.view']],
    'no list at all' => ['thing.view'],
    'a number' => [[7]],
    'a boolean' => [[true]],
]);

it('refuses a posted key that is drawn as a disabled box, whether the role holds its name or not, and writes nothing', function (string $posted): void {
    config()->set('fin-protector.custom', ['bad|key' => ['label' => 'A key with a pipe']]);
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['create' => '123']]]);

    $role = finProtectorRole(['thing.view', 'bad|key']);
    $rows = Permission::query()->count();

    expect(array_map(strval(...), array_keys(app(PermissionTree::class)->disabled('web'))))->toEqualCanonicalizing(['bad|key', '123']);

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', [$posted, 'thing.update'])
        ->call('save')
        ->assertHasErrors(['data.permissions']);

    expect($page->errors()->get('data.permissions'))->toBe(['The permissions hold a key this role was not offered: '.$posted.'.'])
        ->and(finProtectorHeld($role))->toBe(['bad|key', 'thing.view'])
        ->and(Permission::query()->count())->toBe($rows);
})->with([
    'a key spatie cannot use, which the role holds' => ['bad|key'],
    'a name made only of digits, which the role does not hold' => ['123'],
]);

it('refuses a posted null or empty string as no list, and leaves the role\'s permissions as they were', function (mixed $posted): void {
    $role = finProtectorRole(['thing.view', 'legacy.export']);
    $rows = Permission::query()->count();

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.name', 'renamed')
        ->set('data.permissions', $posted)
        ->call('save')
        ->assertHasErrors(['data.permissions']);

    expect($page->errors()->get('data.permissions'))->toBe([__('fin-protector::editor.validation.list')])
        ->and(finProtectorHeld($role))->toBe(['legacy.export', 'thing.view'])
        ->and(Permission::query()->count())->toBe($rows)
        ->and($role->fresh()->name)->toBe('editor');
})->with([
    'null' => [null],
    'an empty string' => [''],
]);

it('writes nothing from its save hook when a state that is no list reaches it unvalidated', function (mixed $state): void {
    $role = finProtectorRole(['thing.view', 'legacy.export']);
    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])->set('data.permissions', $state);

    // A host's own page can save a form's relationships without validating it first.
    $page->instance()->form->saveRelationships();

    expect(finProtectorHeld($role))->toBe(['legacy.export', 'thing.view'])
        ->and(Permission::query()->where('name', 'thing.update')->exists())->toBeFalse();
})->with([
    'null' => [null],
    'an empty string' => [''],
    'a map' => [['a' => 'thing.update']],
]);

it('starts from an empty list on a form that was filled by hand with no list for it, so an untouched field still validates', function (): void {
    $page = Livewire::test(CreateRoleForm::class)->instance();

    // A host's own page or action can fill a form from an array that leaves the field out. Filament leaves such a state null.
    $page->form->fill(['name' => 'prefilled']);

    expect($page->data['permissions'])->toBe([])
        ->and($page->form->getState())->toBe(['name' => 'prefilled']);
});

it('still starts from an empty list when the host gave the field a hook of its own for that moment, and runs the host\'s hook too', function (string $method): void {
    $ran = 0;

    RoleFormResource::$configureField = function (PermissionsField $field) use ($method, &$ran): PermissionsField {
        return $field->{$method}(function (mixed $state) use (&$ran): mixed {
            $ran++;

            return $state;
        });
    };

    $page = Livewire::test(CreateRoleForm::class)->instance();
    $page->form->fill(['name' => 'prefilled']);

    expect($page->data['permissions'])->toBe([])
        ->and($page->form->getState())->toBe(['name' => 'prefilled'])
        ->and($ran)->toBeGreaterThan(0);
})->with(['afterStateHydrated', 'formatStateUsing']);

it('fills in a missing state before the host\'s hook runs, so a hook that takes only a list is handed an empty one on a form filled by hand', function (string $method): void {
    $handed = [];

    RoleFormResource::$configureField = function (PermissionsField $field) use ($method, &$handed): PermissionsField {
        return $field->{$method}(function (array $state) use (&$handed): array {
            $handed[] = $state;

            return $state;
        });
    };

    $page = Livewire::test(CreateRoleForm::class)->instance();
    $handed = [];

    $page->form->fill(['name' => 'prefilled']);

    expect($handed)->toBe([[]])
        ->and($page->data['permissions'])->toBe([]);
})->with(['afterStateHydrated', 'formatStateUsing']);

it('still takes everything the editor offered off the role for a posted empty list', function (): void {
    $role = finProtectorRole(['thing.view', 'post.publish', 'legacy.export']);

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', [])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('data.permissions', []);

    expect(finProtectorHeld($role))->toBe(['legacy.export']);
});

it('leaves a state that is no list as the host\'s hook left it, so the save fails as no list and the role keeps everything it held', function (Closure $configure): void {
    RoleFormResource::$configureField = $configure;
    $role = finProtectorRole(['thing.view', 'post.publish', 'legacy.export']);
    $rows = Permission::query()->count();

    // Nothing is ticked or unticked: the page is saved with what the host's hook put in the field.
    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()]);
    $state = $page->get('data.permissions');

    $page->call('save');

    expect(finProtectorHeld($role))->toBe(['legacy.export', 'post.publish', 'thing.view'])
        ->and($page->errors()->get('data.permissions'))->toBe(['The permissions were not sent as a list.'])
        ->and($state)->not->toBe([])
        ->and(Permission::query()->count())->toBe($rows);
})->with([
    'formatStateUsing() that returns a collection' => [fn (PermissionsField $field) => $field->formatStateUsing(fn (): Collection => collect(['thing.view', 'post.publish']))],
    'formatStateUsing() that returns a string' => [fn (PermissionsField $field) => $field->formatStateUsing(fn (): string => 'thing.view')],
    'afterStateHydrated() that sets a string' => [fn (PermissionsField $field) => $field->afterStateHydrated(fn (PermissionsField $component) => $component->state('thing.view'))],
    'formatStateUsing() that returns an empty collection' => [fn (PermissionsField $field) => $field->formatStateUsing(fn (): Collection => collect())],
    'formatStateUsing() that returns an empty string' => [fn (PermissionsField $field) => $field->formatStateUsing(fn (): string => '')],
    'formatStateUsing() that returns null' => [fn (PermissionsField $field) => $field->formatStateUsing(fn (): mixed => null)],
    'afterStateHydrated() that sets null' => [fn (PermissionsField $field) => $field->afterStateHydrated(fn (PermissionsField $component) => $component->state(null))],
]);

it('gives a user with the role the new permission on the next check, with spatie\'s cache warm before the save', function (): void {
    $role = finProtectorRole(['thing.view']);
    $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com']);
    $user->assignRole($role);

    // Warm spatie's cache, so a save that did not reset it would leave the old answer.
    expect($user->can('thing.update'))->toBeFalse()
        ->and(app(PermissionRegistrar::class)->getCacheRepository()->has(app(PermissionRegistrar::class)->cacheKey))->toBeTrue();

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['thing.update'])
        ->call('save')
        ->assertHasNoErrors();

    $next = User::query()->find($user->getKey());

    expect($next->can('thing.update'))->toBeTrue()
        ->and($next->can('thing.view'))->toBeFalse();
});

it('saves every box the editor offers at once, a custom key and a key two classes build among them, and creates no row for two keys that differ only by case', function (): void {
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users']]);
    config()->set('fin-protector.overrides', [
        // thing.viewAny and Thing.ViewAny differ only by case, so neither is offered.
        ThingResource::class => ['keys' => ['view' => 'Thing.ViewAny']],
        // reports.view is the key of a page and of a widget.
        RevenueChart::class => ['key' => 'reports', 'label' => 'Reports'],
    ]);

    $role = finProtectorRole();
    $offered = app(PermissionTree::class)->offered('web');

    expect($offered)->toContain('thing.create', 'impersonate', 'acme.export', 'reports.view')
        ->and($offered)->not->toContain('Thing.ViewAny', 'thing.viewAny')
        ->and(Permission::query()->count())->toBe(0);

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', $offered)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('data.permissions', $offered);

    $rows = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
    sort($rows, SORT_STRING);

    // The role holds exactly what it was offered, and each of those has one row, on the role's guard.
    expect(finProtectorHeld($role))->toBe($offered)
        ->and($rows)->toBe($offered)
        ->and(Permission::query()->count())->toBe(count($offered));

    $reader = User::create(['name' => 'Reader', 'email' => 'reader@example.com']);
    $reader->assignRole($role);
    $next = User::query()->find($reader->getKey());

    expect($next->can('thing.create'))->toBeTrue()
        ->and($next->can('impersonate'))->toBeTrue()
        ->and($next->can('reports.view'))->toBeTrue()
        ->and($next->can('Thing.ViewAny'))->toBeFalse()
        ->and($next->can('thing.viewAny'))->toBeFalse();
});

it('refuses a tick whose row is stored in another spelling on a database that compares names without case, and gives nothing', function (): void {
    // On MySQL the name column compares without case as it is created. On SQLite NOCASE on the name stands in for that.
    if (DB::getDriverName() === 'sqlite') {
        DB::statement('PRAGMA foreign_keys = OFF');
        DB::statement('DROP TABLE permissions');
        DB::statement('CREATE TABLE permissions (id integer primary key autoincrement, name varchar collate nocase not null, guard_name varchar not null, created_at datetime, updated_at datetime, unique(name, guard_name))');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // An old seeder, or a key setting that changed since: the row is there under a spelling the editor does not offer.
    Permission::create(['name' => 'Thing.View', 'guard_name' => 'web']);
    $role = finProtectorRole();

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['thing.update', 'thing.view'])
        ->call('save')
        ->assertHasErrors(['data.permissions']);

    expect($page->errors()->get('data.permissions'))->toBe(['The database holds a ticked permission under another spelling and compares names without case, so it cannot be given as ticked: Thing.View.'])
        ->and(finProtectorHeld($role))->toBe([])
        ->and(Permission::query()->pluck('name')->all())->toBe(['Thing.View']);

    // Without that tick the save goes through, and the stored row is left alone.
    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['thing.update'])
        ->call('save')
        ->assertHasNoErrors();

    expect(finProtectorHeld($role))->toBe(['thing.update']);
});

it('asks the database for other spellings once per save, and not at all when nothing is ticked', function (): void {
    $role = finProtectorRole(['thing.update']);
    $asked = function (array $ticked) use ($role): int {
        $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])->set('data.permissions', $ticked);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $page->call('save')->assertHasNoErrors();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return count(array_filter($queries, fn (string $sql): bool => str_starts_with(str_replace(['"', '`'], '', $sql), 'select name from permissions where guard_name = ?')));
    };

    expect($asked(['thing.update', 'thing.view']))->toBe(1)
        ->and($asked([]))->toBe(0);
});

it('refuses a posted key of two that differ only by case, and leaves the one the role holds with it through a save that unticks everything', function (): void {
    // thing.viewAny and Thing.ViewAny differ only by case.
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => 'Thing.ViewAny']]]);

    $role = finProtectorRole(['Thing.ViewAny', 'thing.update']);
    $rows = Permission::query()->count();

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        // Held, and drawn as a box nobody can tick: not in the list the form saves, and not in the line about unlisted permissions.
        ->assertSet('data.permissions', ['thing.update'])
        ->assertDontSeeHtml('data-fin-protector-notice="unlisted"')
        ->set('data.permissions', ['thing.viewAny'])
        ->call('save')
        ->assertHasErrors(['data.permissions']);

    expect($page->errors()->get('data.permissions'))->toBe(['The permissions hold a key this role was not offered: thing.viewAny.'])
        ->and(finProtectorHeld($role))->toBe(['Thing.ViewAny', 'thing.update'])
        ->and(Permission::query()->count())->toBe($rows);

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', [])
        ->call('save')
        ->assertHasNoErrors();

    // What the editor offered is gone, and the key it could not offer stays with the role.
    expect(finProtectorHeld($role))->toBe(['Thing.ViewAny'])
        ->and(Permission::query()->count())->toBe($rows);
});

it('saves the list on the create page once the role exists, and never into the role\'s own columns', function (): void {
    Livewire::test(CreateRoleForm::class)
        ->assertSet('data.permissions', [])
        ->set('data.name', 'author')
        ->set('data.permissions', ['post.create', 'post.view'])
        ->call('create')
        ->assertHasNoErrors();

    $role = Role::query()->where('name', 'author')->sole();

    expect(finProtectorHeld($role))->toBe(['post.create', 'post.view'])
        ->and($role->guard_name)->toBe('web')
        ->and(array_keys($role->getAttributes()))->not->toContain('permissions');
});

it('writes nothing when another field fails validation', function (): void {
    $role = finProtectorRole(['thing.view']);

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.name', str_repeat('x', 30))
        ->set('data.permissions', ['thing.update'])
        ->call('save')
        ->assertHasErrors(['data.name'])
        ->assertSet('data.permissions', ['thing.update']);

    expect(finProtectorHeld($role))->toBe(['thing.view']);
});

it('writes nothing from a field that does not take part in the save', function (Closure $configure, bool $validated): void {
    RoleFormResource::$configureField = $configure;
    $role = finProtectorRole(['thing.view']);

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.name', 'renamed')
        ->set('data.permissions', ['thing.update'])
        ->call('save')
        ->assertHasNoErrors();

    expect(finProtectorHeld($role))->toBe(['thing.view'])
        ->and($role->fresh()->name)->toBe('renamed');

    // A tampered list on such a field: refused where the field is still validated, ignored where it is not, written in neither case.
    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['invented.key'])
        ->call('save');

    $validated ? $page->assertHasErrors(['data.permissions']) : $page->assertHasNoErrors();

    expect(finProtectorHeld($role))->toBe(['thing.view']);
})->with([
    'disabled' => [fn (PermissionsField $field) => $field->disabled(), true],
    'hidden' => [fn (PermissionsField $field) => $field->hidden(), false],
    'inside a disabled section' => [fn (PermissionsField $field) => Section::make('Permissions')->disabled()->schema([$field]), true],
    'inside a hidden section' => [fn (PermissionsField $field) => Section::make('Permissions')->hidden()->schema([$field]), false],
]);

it('still saves inside a section that is neither disabled nor hidden', function (): void {
    RoleFormResource::$configureField = fn (PermissionsField $field) => Section::make('Permissions')->schema([$field]);
    $role = finProtectorRole(['thing.view']);

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['thing.update'])
        ->call('save')
        ->assertHasNoErrors();

    expect(finProtectorHeld($role))->toBe(['thing.update']);
});

it('offers a role only what its guard can hold, and creates rows on that guard', function (): void {
    $role = finProtectorRole(['shop.order-item.view', 'thing.view'], 'backoffice');

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        // thing.view belongs to a web panel: this role holds a row of that name on its own guard, and the editor does not list it.
        ->assertSet('data.permissions', ['shop.order-item.view'])
        ->set('data.permissions', ['shop.order-item.update', 'shop.order-item.view'])
        ->call('save')
        ->assertHasNoErrors();

    expect(finProtectorHeld($role))->toBe(['shop.order-item.update', 'shop.order-item.view', 'thing.view'])
        ->and(Permission::query()->where('name', 'shop.order-item.update')->sole()->guard_name)->toBe('backoffice');

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['thing.update'])
        ->call('save')
        ->assertHasErrors(['data.permissions']);
});

it('draws for the panel\'s guard when a saved model has no guard of its own', function (Closure $record): void {
    $this->usesPanel('backoffice', $this->admin);

    $field = PermissionsField::make('permissions')->model($record());

    expect($field->getGuard())->toBe('backoffice')
        ->and($field->getOfferedKeys())->toContain('shop.order-item.view')
        ->and(array_column($field->getTree()['sections'], 'label'))->toBe(['Backoffice panel']);
})->with([
    'a model with no such column' => [fn (): Thing => Thing::create(['name' => 'A thing'])],
    'a role whose guard is empty' => [fn (): Role => Role::create(['name' => 'blank', 'guard_name' => ''])],
]);

it('draws the panels and not General alone on the edit page of a role whose guard is empty', function (): void {
    $role = Role::create(['name' => 'blank', 'guard_name' => '']);

    // post.publish is a key of the admin panel, and nothing but the tree names it.
    expect(substr_count(Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])->html(), 'post.publish'))->toBe(1);
});

it('writes a new role\'s list against the guard the role got, when the field offered for another', function (): void {
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users']]);
    // The form gives the new role a guard of its own. The field has no record yet, so it draws and validates for the panel's guard, web.
    RoleFormResource::$configureField = fn (PermissionsField $field) => Group::make([Hidden::make('guard_name')->default('backoffice'), $field]);

    Livewire::test(CreateRoleForm::class)
        ->set('data.name', 'clerk')
        ->set('data.permissions', ['impersonate', 'thing.view'])
        ->call('create')
        ->assertHasNoErrors();

    $role = Role::query()->where('name', 'clerk')->sole();

    // impersonate has no panel, so both guards are offered it. thing.view belongs to a web panel: it is not written, and no row of that name is created on any guard.
    expect($role->guard_name)->toBe('backoffice')
        ->and(finProtectorHeld($role))->toBe(['impersonate'])
        ->and(Permission::query()->orderBy('name')->get(['name', 'guard_name'])->map->only(['name', 'guard_name'])->all())->toBe([
            ['name' => 'impersonate', 'guard_name' => 'backoffice'],
        ]);
});

it('writes against the role\'s own guard when the field is told another, and keeps what the role held', function (): void {
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users']]);
    RoleFormResource::$configureField = fn (PermissionsField $field) => $field->guard('backoffice');
    $role = finProtectorRole(['thing.view', 'legacy.export']);

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        // Drawn for backoffice: nothing this web role holds is among that guard's keys.
        ->assertSet('data.permissions', [])
        ->set('data.permissions', ['impersonate', 'shop.order-item.view'])
        ->call('save')
        ->assertHasNoErrors();

    // impersonate is offered on both guards and is written, on the role's guard. shop.order-item.view is not offered on web: no row on any guard.
    expect(finProtectorHeld($role))->toBe(['impersonate', 'legacy.export', 'thing.view'])
        ->and(Permission::query()->where('name', 'shop.order-item.view')->exists())->toBeFalse()
        ->and(Permission::query()->where('name', 'impersonate')->sole()->guard_name)->toBe('web');
});

it('saves a key that arrived in the registry after it forgot within one request', function (): void {
    $role = finProtectorRole();

    // Read once before the change, as a command or a test that opened the editor earlier in the same process has.
    expect(app(PermissionTree::class)->offered('web'))->not->toContain('brand.new');

    config()->set('fin-protector.custom', ['brand.new' => ['label' => 'Brand new']]);
    FinProtector::forget();

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['brand.new'])
        ->call('save')
        ->assertHasNoErrors();

    expect(finProtectorHeld($role))->toBe(['brand.new']);
});

it('refuses a key that left the registry after it forgot within one request, and creates no row for it', function (): void {
    config()->set('fin-protector.custom', ['going.away' => ['label' => 'Going away']]);
    $role = finProtectorRole();

    expect(app(PermissionTree::class)->offered('web'))->toContain('going.away');

    config()->set('fin-protector.custom', []);
    FinProtector::forget();

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['going.away'])
        ->call('save')
        ->assertHasErrors(['data.permissions']);

    expect(finProtectorHeld($role))->toBe([])
        ->and(Permission::query()->where('name', 'going.away')->exists())->toBeFalse();
});

it('names each key that stopped being offered while the page was open, when that page is saved', function (array $leaving, string $message): void {
    config()->set('fin-protector.custom', array_fill_keys($leaving, []));
    $role = finProtectorRole();

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', [...$leaving, 'thing.view']);

    // What the next request finds: a registry without those keys.
    config()->set('fin-protector.custom', []);
    FinProtector::forget();

    $page->call('save')->assertHasErrors(['data.permissions']);

    expect($page->errors()->get('data.permissions'))->toBe([$message])
        ->and(finProtectorHeld($role))->toBe([]);
})->with([
    'one key' => [['going.away'], 'The permissions hold a key this role was not offered: going.away.'],
    'two keys' => [['going.away', 'gone.too'], 'The permissions hold keys this role was not offered: going.away, gone.too.'],
]);

it('names the first ten keys that stopped being offered and counts the rest, however many a page posts', function (int $posted, string $message): void {
    $role = finProtectorRole();
    $keys = array_map(fn (int $number): string => sprintf('gone.%02d', $number), range(1, $posted));

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', [...$keys, 'thing.view'])
        ->call('save')
        ->assertHasErrors(['data.permissions']);

    expect($page->errors()->get('data.permissions'))->toBe([$message])
        ->and(finProtectorHeld($role))->toBe([]);
})->with([
    'ten' => [10, 'The permissions hold keys this role was not offered: gone.01, gone.02, gone.03, gone.04, gone.05, gone.06, gone.07, gone.08, gone.09, gone.10.'],
    'eleven' => [11, 'The permissions hold keys this role was not offered: gone.01, gone.02, gone.03, gone.04, gone.05, gone.06, gone.07, gone.08, gone.09, gone.10 and 1 more.'],
    'three hundred' => [300, 'The permissions hold keys this role was not offered: gone.01, gone.02, gone.03, gone.04, gone.05, gone.06, gone.07, gone.08, gone.09, gone.10 and 290 more.'],
]);

it('names what is no key at all by its type, and a key posted twice once', function (): void {
    $role = finProtectorRole();

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['invented.key', 7, ['thing.view'], 'invented.key', 'thing.view'])
        ->call('save')
        ->assertHasErrors(['data.permissions']);

    expect($page->errors()->get('data.permissions'))->toBe(['The permissions hold keys this role was not offered: invented.key, int, array.']);
});

it('names a refused key exactly as it was posted, whatever it holds: nothing in it is filled in as a placeholder', function (string $posted): void {
    $role = finProtectorRole();

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', [$posted, 'thing.view'])
        ->call('save')
        ->assertHasErrors(['data.permissions']);

    expect($page->errors()->get('data.permissions'))->toBe(['The permissions hold a key this role was not offered: '.$posted.'.'])
        ->and(finProtectorHeld($role))->toBe([]);
})->with([
    'the field\'s name, in small letters' => ['viewAny:attribute'],
    'the field\'s name, with a capital' => ['ViewAny:Attribute'],
    'the field\'s name, in capitals' => ['VIEW_ANY:ATTRIBUTE'],
    'what was posted' => ['view:input'],
    'the place in a list' => ['view:index:position:ordinal-position'],
    'the message\'s own placeholder' => ['view:keys:Keys:KEYS'],
]);

it('prints a refused key as text in the page, also when the host allowed HTML in the field\'s messages', function (bool $allowsHtml): void {
    RoleFormResource::$configureField = fn (PermissionsField $field): PermissionsField => $field->allowHtmlValidationMessages($allowsHtml);
    $role = finProtectorRole();

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['<mark>invented</mark>:Attribute'])
        ->call('save')
        ->assertHasErrors(['data.permissions'])
        ->assertSee('The permissions hold a key this role was not offered: <mark>invented</mark>:Attribute.')
        ->assertDontSee('<mark>invented</mark>', false);
})->with([
    'by default' => [false],
    'with HTML allowed' => [true],
]);

it('reads the role\'s permission names once for a request, whatever asks for them', function (): void {
    $role = finProtectorRole(['thing.view', 'legacy.export']);
    $page = null;

    // Opening the page: the state, the disabled boxes and the line about unlisted names all need the list.
    $opening = finProtectorNameReads(function () use (&$page, $role): void {
        $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])->assertSet('data.permissions', ['thing.view']);
    });

    // A request that only draws the page again.
    $drawing = finProtectorNameReads(fn () => $page->set('data.name', 'renamed'));

    $page->set('data.permissions', ['thing.update']);

    // A save: the state is loaded again once the list is written, and the page is drawn.
    $saving = finProtectorNameReads(fn () => $page->call('save')->assertHasNoErrors()->assertSet('data.permissions', ['thing.update']));

    expect([$opening, $drawing, $saving])->toBe([1, 1, 1]);
});

it('loads the state from the table as it is then, whatever the field read earlier in the same request', function (): void {
    $role = finProtectorRole(['thing.view']);
    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])->instance();

    $page->form->fill($page->getRecord()->attributesToArray());

    expect($page->data['permissions'])->toBe(['thing.view']);

    // Something of the host's own writes to the same role, and fills the form again.
    app(RolePermissionWriter::class)->apply($page->getRecord(), ['thing.update'], ['thing.update', 'thing.view']);
    $page->form->fill($page->getRecord()->attributesToArray());

    expect($page->data['permissions'])->toBe(['thing.update']);
});

it('reads the names again for another record, on a field object that already read one', function (): void {
    $editor = finProtectorRole(['thing.view']);
    $author = Role::create(['name' => 'author', 'guard_name' => 'web']);
    $author->givePermissionTo(Permission::findOrCreate('post.create', 'web'));

    $field = PermissionsField::make('permissions')->model($editor);

    expect($field->getHeldNames())->toBe(['thing.view']);

    // A container that draws one field for many records hands the same object, or a copy of it, the next record.
    expect($field->model($author)->getHeldNames())->toBe(['post.create'])
        ->and($field->getClone()->model($editor)->getHeldNames())->toBe(['thing.view']);
});

it('keeps the list out of a second save that changed nothing: no query writes', function (): void {
    $role = finProtectorRole(['thing.view']);
    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()]);

    DB::enableQueryLog();
    $page->call('save')->assertHasNoErrors();
    $writes = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => ! str_starts_with(strtolower($sql), 'select')));
    DB::disableQueryLog();

    expect(array_values(array_filter($writes, fn (string $sql): bool => str_contains($sql, 'permission'))))->toBe([]);
});

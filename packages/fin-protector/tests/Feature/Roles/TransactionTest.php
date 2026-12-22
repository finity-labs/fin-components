<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Resources\Roles\Pages\ListRoles;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Pages\HookedCreateRole;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Pages\HookedEditRole;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\SecondPermission;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\SecondRole;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test']);
    $this->usesPanel('admin', $this->admin);
    $this->offered = app(PermissionTree::class)->offered('web');

    // The panel has page transactions off, as Filament ships it. What the tests below see is the pages' own.
    expect(filament()->getCurrentPanel()->hasDatabaseTransactions())->toBeFalse();
});

afterEach(function (): void {
    HookedEditRole::$onUpdate = HookedEditRole::$onAfterSave = HookedCreateRole::$onAfterCreate = null;
});

it('writes no permission when the role itself fails to save', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $key = $this->offered[0];

    HookedEditRole::$onUpdate = function (): void {
        throw new RuntimeException('the role did not save');
    };

    try {
        Livewire::test(HookedEditRole::class, ['record' => $role->getKey()])->fillForm(['name' => 'writer', 'permissions' => [$key]])->call('save');
    } catch (RuntimeException $exception) {
        $thrown = $exception->getMessage();
    }

    expect($thrown ?? null)->toBe('the role did not save')
        ->and($role->fresh()->name)->toBe('editor')
        ->and($role->fresh()->permissions()->pluck('name')->all())->toBe([])
        ->and(Permission::query()->where('name', $key)->exists())->toBeFalse()
        ->and(DB::transactionLevel())->toBe(0);
});

it('creates no role when something after it fails', function (): void {
    $key = $this->offered[0];

    HookedCreateRole::$onAfterCreate = function (): void {
        throw new RuntimeException('a hook failed');
    };

    try {
        Livewire::test(HookedCreateRole::class)->fillForm(['name' => 'writer', 'permissions' => [$key]])->call('create');
    } catch (RuntimeException $exception) {
        $thrown = $exception->getMessage();
    }

    expect($thrown ?? null)->toBe('a hook failed')
        ->and(Role::query()->where('name', 'writer')->exists())->toBeFalse()
        ->and(Permission::query()->where('name', $key)->exists())->toBeFalse()
        ->and(DB::transactionLevel())->toBe(0);
});

it('forgets what spatie cached while a save that failed was open', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $holder = User::create(['name' => 'Holder', 'email' => 'holder@example.test']);
    $holder->assignRole($role);
    $key = $this->offered[0];

    HookedEditRole::$onAfterSave = function (): void {
        // Anything that asks spatie between the write and the failure fills its cache with rows that are about to be rolled back.
        app(PermissionRegistrar::class)->getPermissions();

        throw new RuntimeException('a hook failed');
    };

    try {
        Livewire::test(HookedEditRole::class, ['record' => $role->getKey()])->fillForm(['permissions' => [$key]])->call('save');
    } catch (RuntimeException) {
    }

    // The next request: a registrar that knows only what the cache store holds.
    $registrar = app(PermissionRegistrar::class);
    $registrar->clearPermissionsCollection();
    $cached = $registrar->getCacheRepository()->get($registrar->cacheKey);

    expect($role->fresh()->permissions()->count())->toBe(0)
        ->and($cached)->toBeNull()
        ->and(User::query()->find($holder->getKey())->hasPermissionTo(Permission::findOrCreate($key, 'web')))->toBeFalse();
});

it('saves the name and the permissions together when nothing fails', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $key = $this->offered[0];

    Livewire::test(HookedEditRole::class, ['record' => $role->getKey()])->fillForm(['name' => 'writer', 'permissions' => [$key]])->call('save')->assertHasNoFormErrors();

    expect($role->fresh()->name)->toBe('writer')
        ->and($role->fresh()->permissions()->pluck('name')->all())->toBe([$key])
        ->and(DB::transactionLevel())->toBe(0);
});

it('leaves no transaction open after a save that validation refused', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    Livewire::test(HookedEditRole::class, ['record' => $role->getKey()])->fillForm(['name' => ''])->call('save')->assertHasFormErrors(['name' => 'required']);
    Livewire::test(HookedCreateRole::class)->fillForm(['name' => ''])->call('create')->assertHasFormErrors(['name' => 'required']);

    expect(DB::transactionLevel())->toBe(0)
        ->and(Role::query()->pluck('name')->all())->toBe(['editor']);
});

/**
 * Puts spatie's tables and its two models on a connection of their own, which
 * is not the app's default, and makes the role "editor" there.
 */
function finProtectorRoleOnSecondConnection(): SecondRole
{
    config()->set('database.connections.second', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]);

    DB::setDefaultConnection('second');
    (include dirname(__DIR__, 3).'/vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    DB::setDefaultConnection('testing');

    $registrar = app(PermissionRegistrar::class);
    $registrar->setRoleClass(SecondRole::class);
    $registrar->setPermissionClass(SecondPermission::class);
    config()->set('permission.models.role', SecondRole::class);
    config()->set('permission.models.permission', SecondPermission::class);

    Gate::policy(SecondRole::class, OpenRolePolicy::class);

    return SecondRole::create(['name' => 'editor', 'guard_name' => 'web']);
}

it('writes nothing on a role model of another connection when the role fails to save', function (): void {
    $role = finProtectorRoleOnSecondConnection();
    $key = $this->offered[0];

    HookedEditRole::$onUpdate = function (): void {
        throw new RuntimeException('the role did not save');
    };

    try {
        Livewire::test(HookedEditRole::class, ['record' => $role->getKey()])->fillForm(['name' => 'writer', 'permissions' => [$key]])->call('save');
    } catch (RuntimeException $exception) {
        $thrown = $exception->getMessage();
    }

    expect($thrown ?? null)->toBe('the role did not save')
        ->and($role->getConnectionName())->toBe('second')
        ->and($role->fresh()->name)->toBe('editor')
        ->and($role->fresh()->permissions()->pluck('name')->all())->toBe([])
        ->and(SecondPermission::query()->where('name', $key)->exists())->toBeFalse()
        ->and(DB::connection('second')->transactionLevel())->toBe(0)
        ->and(DB::connection('testing')->transactionLevel())->toBe(0);

    HookedEditRole::$onUpdate = null;

    Livewire::test(HookedEditRole::class, ['record' => $role->getKey()])->fillForm(['name' => 'writer', 'permissions' => [$key]])->call('save')->assertHasNoFormErrors();

    expect($role->fresh()->name)->toBe('writer')
        ->and($role->fresh()->permissions()->pluck('name')->all())->toBe([$key])
        ->and(DB::connection('second')->transactionLevel())->toBe(0);
});

it('leaves no copy of a role on another connection when its permissions cannot be copied, and copies it whole when they can', function (): void {
    $role = finProtectorRoleOnSecondConnection();
    $key = $this->offered[0];
    $role->givePermissionTo(SecondPermission::findOrCreate($key, 'web'));

    $fails = true;

    DB::listen(function ($query) use (&$fails): void {
        if ($fails && str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'role_has_permissions')) {
            throw new RuntimeException('the copy failed');
        }
    });

    try {
        Livewire::test(ListRoles::class)->callTableAction('replicate', $role, data: ['name' => 'copy']);
    } catch (RuntimeException $exception) {
        $thrown = $exception->getMessage();
    }

    expect($thrown ?? null)->toBe('the copy failed')
        ->and($role->getConnectionName())->toBe('second')
        ->and(SecondRole::query()->orderBy('id')->pluck('name')->all())->toBe(['editor'])
        ->and(DB::connection('second')->transactionLevel())->toBe(0)
        ->and(DB::connection('testing')->transactionLevel())->toBe(0);

    $fails = false;

    Livewire::test(ListRoles::class)->callTableAction('replicate', $role, data: ['name' => 'copy'])->assertHasNoTableActionErrors();

    expect(SecondRole::query()->where('name', 'copy')->sole()->permissions()->pluck('name')->all())->toBe([$key])
        ->and(DB::connection('second')->transactionLevel())->toBe(0)
        ->and(DB::connection('testing')->transactionLevel())->toBe(0);
});

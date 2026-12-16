<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Roles\RolePermissionWriter;
use FinityLabs\FinProtector\Tests\Fixtures\Models\TextKeyPermission;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

function finProtectorNames(Role $role): array
{
    $names = Role::query()->find($role->getKey())->permissions()->pluck('name')->all();
    sort($names, SORT_STRING);

    return $names;
}

/**
 * Whether the installed spatie announces a give and a take at all. 6.12
 * does not. 6.25 names its events without "Event" at the end, and 8.6
 * with it.
 */
function finProtectorSpatieHasEvents(): bool
{
    return class_exists('Spatie\Permission\Events\PermissionAttachedEvent') || class_exists('Spatie\Permission\Events\PermissionAttached');
}

/**
 * Writes down what spatie's own events say from here on, as ['attached' or
 * 'detached', names] rows. A give carries ids and a take carries models.
 *
 * @param  list<array{0: string, 1: list<string>}>  $announced
 */
function finProtectorRecordsSpatieEvents(array &$announced): void
{
    config()->set('permission.events_enabled', true);

    Event::listen('Spatie\Permission\Events\Permission*', function (string $event, array $payload) use (&$announced): void {
        $carried = $payload[0]->permissionsOrIds;
        $ids = array_map(fn (mixed $permission): mixed => $permission instanceof Model ? $permission->getKey() : $permission, $carried instanceof Model ? [$carried] : collect($carried)->all());
        $names = Permission::query()->whereKey($ids)->pluck('name')->all();
        sort($names, SORT_STRING);

        $announced[] = [str_contains($event, 'Attached') ? 'attached' : 'detached', $names];
    });
}

/**
 * Another request creates the row of $name on $guard between the writer's
 * read of the rows and its own insert. One connection cannot run two
 * requests, so the row is written the moment the writer has looked for that
 * name.
 */
function finProtectorAnotherRequestCreates(string $name, string $guard): void
{
    $created = false;

    DB::listen(function (QueryExecuted $query) use (&$created, $name, $guard): void {
        if (! $created && str_starts_with(strtolower($query->sql), 'select') && in_array($name, $query->bindings, true)) {
            $created = true;
            DB::table('permissions')->insert(['name' => $name, 'guard_name' => $guard]);
        }
    });
}

it('ignores a wanted key that was not offered, and keeps a held one that was not offered', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate('legacy.export', 'web'), Permission::findOrCreate('thing.view', 'web'));

    app(RolePermissionWriter::class)->apply($role, ['thing.update', 'invented', 7, ['thing.view'], 'thing.update'], ['thing.view', 'thing.update']);

    expect(finProtectorNames($role))->toBe(['legacy.export', 'thing.update'])
        ->and(Permission::query()->where('name', 'invented')->exists())->toBeFalse();
});

it('tries to create the row of a key once, when the key is wanted twice', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $attempts = [];

    Permission::creating(function (Permission $permission) use (&$attempts): void {
        $attempts[] = $permission->name;
    });

    app(RolePermissionWriter::class)->apply($role, ['thing.update', 'thing.update'], ['thing.update']);

    // A second try would be an insert the database refuses, for a row the first try made.
    expect($attempts)->toBe(['thing.update'])
        ->and(finProtectorNames($role))->toBe(['thing.update']);
});

it('takes nothing off a role when nothing is to be revoked', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate('legacy.export', 'web'), Permission::findOrCreate('thing.view', 'web'));

    app(RolePermissionWriter::class)->apply($role, ['thing.view'], ['thing.view', 'thing.update']);

    expect(finProtectorNames($role))->toBe(['legacy.export', 'thing.view']);
});

it('tells spatie\'s listeners only what a save changed: nothing of a permission the role already held, and nothing of a take when nothing was taken', function (array $wanted, array $expected): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate('legacy.export', 'web'), Permission::findOrCreate('thing.view', 'web'));

    $announced = [];
    finProtectorRecordsSpatieEvents($announced);

    app(RolePermissionWriter::class)->apply($role, $wanted, ['thing.view', 'thing.update']);

    expect($announced)->toBe($expected);
})->with([
    'a give next to a permission the role holds' => [['thing.view', 'thing.update'], [['attached', ['thing.update']]]],
    'nothing changed' => [['thing.view'], []],
    'a take' => [[], [['detached', ['thing.view']]]],
    'a give and a take' => [['thing.update'], [['attached', ['thing.update']], ['detached', ['thing.view']]]],
])->skip(fn (): bool => ! finProtectorSpatieHasEvents(), 'This spatie release announces nothing.');

it('matches rows by exact name where spatie\'s own lookup compares loosely', function (): void {
    // spatie's own lookup takes "1e1" for the row named "10": it compares loosely.
    Permission::create(['name' => '10', 'guard_name' => 'web']);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    app(RolePermissionWriter::class)->apply($role, ['1e1'], ['1e1']);

    expect(finProtectorNames($role))->toBe(['1e1'])
        ->and(Permission::query()->where('name', '1e1')->count())->toBe(1);
});

it('gives permission models, so a key that looks like an id is never read as one', function (): void {
    // Handed to spatie as a string, a key shaped like a UUID is looked up as an id.
    $first = Permission::create(['name' => 'first', 'guard_name' => 'web']);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $uuid = '0193a5a0-7b1c-7c3e-8f6a-2b7e1c9d4f10';

    app(RolePermissionWriter::class)->apply($role, [$uuid], [$uuid]);

    expect(finProtectorNames($role))->toBe([$uuid])
        ->and($first->fresh()->roles()->count())->toBe(0);
});

it('creates a missing row on the role\'s own guard, and leaves a row of the same name on another guard alone', function (): void {
    $onWeb = Permission::create(['name' => 'shop.order-item.view', 'guard_name' => 'web']);
    $role = Role::create(['name' => 'clerk', 'guard_name' => 'backoffice']);

    app(RolePermissionWriter::class)->apply($role, ['shop.order-item.view'], ['shop.order-item.view']);

    $held = Role::query()->find($role->getKey())->permissions()->get();

    expect($held)->toHaveCount(1)
        ->and($held[0]->name)->toBe('shop.order-item.view')
        ->and($held[0]->guard_name)->toBe('backoffice')
        ->and($held[0]->getKey())->not->toBe($onWeb->getKey())
        ->and($onWeb->fresh()->roles()->count())->toBe(0);
});

it('refuses a role that was never saved, and creates no permission row for it', function (): void {
    $role = new Role(['name' => 'ghost', 'guard_name' => 'web']);

    expect(fn () => app(RolePermissionWriter::class)->apply($role, ['thing.view'], ['thing.view']))
        ->toThrow(function (InvalidArgumentException $exception): void {
            expect($exception::class)->toBe(InvalidArgumentException::class)
                ->and($exception->getMessage())->toBe(Role::class.' is not saved: a role has to exist before its permissions are written.');
        });

    expect(Permission::query()->count())->toBe(0)
        ->and(DB::table('role_has_permissions')->count())->toBe(0)
        ->and(Role::query()->count())->toBe(0);
});

it('refuses a model that has none of spatie\'s three methods, and names them', function (bool $isConfiguredAsTheRole): void {
    $thing = Thing::create(['name' => 'A thing']);

    // A host can configure a role class of its own that lacks them. Then the check for the class lets it through, and this one is the only one left.
    if ($isConfiguredAsTheRole) {
        app(PermissionRegistrar::class)->setRoleClass(Thing::class);
    }

    expect(fn () => app(RolePermissionWriter::class)->apply($thing, ['thing.view'], ['thing.view']))
        ->toThrow(function (InvalidArgumentException $exception): void {
            expect($exception::class)->toBe(InvalidArgumentException::class)
                ->and($exception->getMessage())->toBe(Thing::class.' is no spatie role: it has no permissions(), givePermissionTo() or revokePermissionTo().');
        });

    expect(Permission::query()->count())->toBe(0);
})->with([
    'a model of another class' => [false],
    'a model of the class spatie is configured with' => [true],
]);

it('refuses a model that is no role of the class spatie is configured with, by its own check and with nothing written', function (): void {
    // A user has all three of spatie's methods, so asking for the methods alone lets it through.
    $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com']);

    expect(fn () => app(RolePermissionWriter::class)->apply($user, ['thing.view'], ['thing.view']))
        ->toThrow(function (InvalidArgumentException $exception): void {
            // spatie's own exceptions are of this kind too, so the class is compared and not only matched.
            expect($exception::class)->toBe(InvalidArgumentException::class)
                ->and($exception->getMessage())->toBe(User::class.' is no role: spatie is configured with '.Role::class.'.');
        });

    expect(Permission::query()->count())->toBe(0)
        ->and(DB::table('model_has_permissions')->count())->toBe(0);
});

it('resets the cache after the outer transaction commits, and writes nothing when it rolls back', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $registrar = app(PermissionRegistrar::class);

    DB::beginTransaction();
    app(RolePermissionWriter::class)->apply($role, ['thing.view'], ['thing.view']);
    // Another reader fills the cache before the commit, with what it can see.
    $registrar->getPermissions();
    $warmBeforeCommit = $registrar->getCacheRepository()->has($registrar->cacheKey);
    DB::commit();

    expect($warmBeforeCommit)->toBeTrue()
        ->and($registrar->getCacheRepository()->has($registrar->cacheKey))->toBeFalse()
        ->and(finProtectorNames($role))->toBe(['thing.view']);

    DB::beginTransaction();
    app(RolePermissionWriter::class)->apply($role, [], ['thing.view']);
    DB::rollBack();

    expect(finProtectorNames($role))->toBe(['thing.view']);
});

it('gives what the table says the role lacks, when the role was loaded as holding it before another request took it', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate('thing.view', 'web'));
    $role->load('permissions');

    // Another request unticks the box in the meantime. This model still says the role holds the row.
    DB::table('role_has_permissions')->where('role_id', $role->getKey())->delete();

    expect($role->permissions->pluck('name')->all())->toBe(['thing.view']);

    app(RolePermissionWriter::class)->apply($role, ['thing.view'], ['thing.view']);

    expect(finProtectorNames($role))->toBe(['thing.view']);
});

it('leaves no list of permissions loaded on the role after a save, so a read after the transaction around it rolled back is from the table', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    config()->set('permission.events_enabled', true);

    // spatie drops the loaded list itself after a give. A listener of its event that reads the role's permissions loads it again, inside the transaction.
    Event::listen('Spatie\Permission\Events\Permission*', fn (string $event, array $payload) => $payload[0]->model->permissions);

    DB::beginTransaction();
    app(RolePermissionWriter::class)->apply($role, ['thing.view'], ['thing.view']);
    DB::rollBack();

    expect($role->permissions->pluck('name')->all())->toBe([])
        ->and(finProtectorNames($role))->toBe([]);
})->skip(fn (): bool => ! finProtectorSpatieHasEvents(), 'This spatie release announces nothing.');

it('leaves nothing behind when a save fails half-way: the row it created and what it gave are taken back', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate('thing.view', 'web'));

    // The give goes through, and then the database refuses the revoke, as a lock or a failing trigger of the host's would.
    DB::statement(DB::getDriverName() === 'mysql'
        ? "CREATE TRIGGER refuse_revoke BEFORE DELETE ON role_has_permissions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused'"
        : "CREATE TRIGGER refuse_revoke BEFORE DELETE ON role_has_permissions BEGIN SELECT RAISE(ABORT, 'refused'); END");

    try {
        expect(fn () => app(RolePermissionWriter::class)->apply($role, ['thing.update'], ['thing.view', 'thing.update']))
            ->toThrow(QueryException::class, 'refused');
    } finally {
        // A server keeps the trigger after the test, where in-memory SQLite is gone with it.
        DB::statement('DROP TRIGGER IF EXISTS refuse_revoke');
    }

    expect(finProtectorNames($role))->toBe(['thing.view'])
        ->and(Permission::query()->where('name', 'thing.update')->exists())->toBeFalse();
});

it('gives the row another request created a moment ago, and takes back what a listener wrote for the insert the database refused', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    finProtectorAnotherRequestCreates('thing.view', 'web');

    // A host's own listener that writes when a permission is about to be created.
    Permission::creating(fn (Permission $permission) => Thing::create(['name' => 'Creating '.$permission->name]));

    app(RolePermissionWriter::class)->apply($role, ['thing.view', 'thing.update'], ['thing.view', 'thing.update']);

    expect(finProtectorNames($role))->toBe(['thing.update', 'thing.view'])
        ->and(Permission::query()->count())->toBe(2)
        // The insert of thing.view was refused, and the note written for it went with it.
        ->and(Thing::query()->pluck('name')->all())->toBe(['Creating thing.update']);
});

it('gives the row another connection committed after this one began to read, on a server where a transaction reads from a snapshot', function (bool $pageOpenedATransaction): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    config()->set('database.connections.second', config('database.connections.testing'));

    try {
        if ($pageOpenedATransaction) {
            DB::beginTransaction();
            // The page read before it wrote, and from then on this connection sees the table as it was at that moment.
            Role::query()->count();
            DB::connection('second')->table('permissions')->insert(['name' => 'thing.view', 'guard_name' => 'web']);
        } else {
            // Committed by the other connection the moment the writer has looked for the name.
            $created = false;

            DB::listen(function (QueryExecuted $query) use (&$created): void {
                if (! $created && $query->connectionName === 'testing' && str_starts_with(strtolower($query->sql), 'select') && in_array('thing.view', $query->bindings, true)) {
                    $created = true;
                    DB::connection('second')->table('permissions')->insert(['name' => 'thing.view', 'guard_name' => 'web']);
                }
            });
        }

        app(RolePermissionWriter::class)->apply($role, ['thing.view', 'thing.update'], ['thing.view', 'thing.update']);

        if ($pageOpenedATransaction) {
            DB::commit();
        }

        expect(DB::connection('second')->table('permissions')->orderBy('name')->pluck('name')->all())->toBe(['thing.update', 'thing.view'])
            ->and(finProtectorNames($role))->toBe(['thing.update', 'thing.view']);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        DB::purge('second');
    }
})->with([
    'the writer\'s own transaction' => [false],
    'a transaction the page opened' => [true],
])->skip(fn (): bool => getenv('FIN_PROTECTOR_TEST_DB') !== 'mysql', 'In-memory SQLite has one connection and no snapshot.');

it('gives the row on the role\'s own guard after a refused insert, when another guard has a row of that name too', function (): void {
    $onBackoffice = Permission::create(['name' => 'impersonate', 'guard_name' => 'backoffice']);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    finProtectorAnotherRequestCreates('impersonate', 'web');

    app(RolePermissionWriter::class)->apply($role, ['impersonate'], ['impersonate']);

    $held = Role::query()->find($role->getKey())->permissions()->get();

    expect($held)->toHaveCount(1)
        ->and($held[0]->name)->toBe('impersonate')
        ->and($held[0]->guard_name)->toBe('web')
        ->and($onBackoffice->fresh()->roles()->count())->toBe(0)
        ->and(Permission::query()->count())->toBe(2);
});

it('treats two keys that are one row as one permission on a database that compares names without case', function (): void {
    // On MySQL the name column compares without case as it is created. On SQLite NOCASE on the name stands in for that.
    if (DB::getDriverName() === 'sqlite') {
        DB::statement('PRAGMA foreign_keys = OFF');
        DB::statement('DROP TABLE permissions');
        DB::statement('CREATE TABLE permissions (id integer primary key autoincrement, name varchar collate nocase not null, guard_name varchar not null, created_at datetime, updated_at datetime, unique(name, guard_name))');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $offered = ['Thing.View', 'thing.view'];

    // Both spellings ticked: one row, named as the first one was written.
    app(RolePermissionWriter::class)->apply($role, ['Thing.View', 'thing.view'], $offered);

    expect(finProtectorNames($role))->toBe(['Thing.View'])
        ->and(Permission::query()->count())->toBe(1);

    // The other spelling alone still means that row: it is neither given twice nor taken away.
    app(RolePermissionWriter::class)->apply($role, ['thing.view'], $offered);

    expect(finProtectorNames($role))->toBe(['Thing.View']);

    app(RolePermissionWriter::class)->apply($role, [], $offered);

    expect(finProtectorNames($role))->toBe([])
        ->and(Permission::query()->count())->toBe(1);
});

it('tells two permission rows apart by their exact id, also when the ids are text that reads as one number', function (): void {
    Schema::create('text_permissions', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('name');
        $table->string('guard_name');
        $table->timestamps();
    });

    Schema::create('text_role_has_permissions', function (Blueprint $table): void {
        $table->string('permission_id');
        $table->unsignedBigInteger('role_id');
        $table->primary(['permission_id', 'role_id']);
    });

    config()->set('permission.table_names.permissions', 'text_permissions');
    config()->set('permission.table_names.role_has_permissions', 'text_role_has_permissions');
    config()->set('permission.models.permission', TextKeyPermission::class);
    app(PermissionRegistrar::class)->setPermissionClass(TextKeyPermission::class);

    // "7" and "007" are two rows. Compared as numbers they would be one.
    DB::table('text_permissions')->insert([
        ['id' => '7', 'name' => 'thing.view', 'guard_name' => 'web'],
        ['id' => '007', 'name' => 'thing.create', 'guard_name' => 'web'],
        ['id' => '1e1', 'name' => 'thing.update', 'guard_name' => 'web'],
        ['id' => '10', 'name' => 'thing.delete', 'guard_name' => 'web'],
    ]);

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    DB::table('text_role_has_permissions')->insert([['permission_id' => '7', 'role_id' => $role->getKey()], ['permission_id' => '10', 'role_id' => $role->getKey()]]);

    $held = fn (): array => DB::table('text_role_has_permissions')->where('role_id', $role->getKey())->orderBy('permission_id')->pluck('permission_id')->all();
    $offered = ['thing.view', 'thing.create', 'thing.update', 'thing.delete'];

    // Given: the wanted row is not held, though a held row's id reads as the same number.
    app(RolePermissionWriter::class)->apply($role, ['thing.view', 'thing.create', 'thing.delete'], $offered);

    expect($held())->toBe(['007', '10', '7']);

    // Taken: the held row is not wanted, though a wanted row's id reads as the same number.
    app(RolePermissionWriter::class)->apply($role, ['thing.create', 'thing.update'], $offered);

    expect($held())->toBe(['007', '1e1']);
});

it('touches the role when its permissions change and only then', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate('thing.view', 'web'));
    $offered = ['thing.view', 'thing.update'];
    $writer = app(RolePermissionWriter::class);
    $before = $role->fresh()->updated_at;

    $this->travel(5)->minutes();
    $writer->apply($role, ['thing.view'], $offered);

    expect($role->fresh()->updated_at->equalTo($before))->toBeTrue();

    $writer->apply($role, ['thing.view', 'thing.update'], $offered);
    $given = $role->fresh()->updated_at;

    expect($given->greaterThan($before))->toBeTrue();

    $this->travel(5)->minutes();
    $writer->apply($role, [], $offered);

    expect($role->fresh()->updated_at->greaterThan($given))->toBeTrue();
});

it('copies every row a role holds onto another role, whatever its name or guard, and takes nothing off either', function (): void {
    $source = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $source->givePermissionTo(Permission::findOrCreate('thing.view', 'web'), Permission::findOrCreate('legacy.export', 'web'));
    // A row of another guard, as an app that changed guards has them. spatie's own give refuses it.
    DB::table('role_has_permissions')->insert(['permission_id' => Permission::create(['name' => 'thing.update', 'guard_name' => 'backoffice'])->getKey(), 'role_id' => $source->getKey()]);

    $copy = Role::create(['name' => 'copy', 'guard_name' => 'web']);
    $copy->givePermissionTo(Permission::findOrCreate('thing.delete', 'web'));
    // Loaded before the copy, as a page that showed the role has it.
    $copy->load('permissions');

    $holder = User::create(['name' => 'Holder', 'email' => 'holder@example.test']);
    $holder->assignRole($copy);

    expect($holder->can('legacy.export'))->toBeFalse();

    app(RolePermissionWriter::class)->copy($source, $copy);

    $rows = fn (Role $role): array => DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'permission_id')->where('role_id', $role->getKey())->orderBy('permissions.id')->get()->map(fn (object $row): string => $row->name.'@'.$row->guard_name)->all();

    expect($rows($copy))->toBe(['thing.view@web', 'legacy.export@web', 'thing.update@backoffice', 'thing.delete@web'])
        ->and($rows($source))->toBe(['thing.view@web', 'legacy.export@web', 'thing.update@backoffice'])
        ->and($copy->relationLoaded('permissions'))->toBeFalse()
        // The cache was reset, so the copy's holder has the permission at once.
        ->and(User::query()->find($holder->getKey())->can('legacy.export'))->toBeTrue();
});

it('resets the cache after a copy only when the transaction around it commits', function (): void {
    $source = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $source->givePermissionTo(Permission::findOrCreate('thing.view', 'web'));
    $copy = Role::create(['name' => 'copy', 'guard_name' => 'web']);
    $registrar = app(PermissionRegistrar::class);

    DB::beginTransaction();
    app(RolePermissionWriter::class)->copy($source, $copy);
    $registrar->getPermissions();
    $warmBeforeCommit = $registrar->getCacheRepository()->has($registrar->cacheKey);
    DB::commit();

    expect($warmBeforeCommit)->toBeTrue()
        ->and($registrar->getCacheRepository()->has($registrar->cacheKey))->toBeFalse()
        ->and(finProtectorNames($copy))->toBe(['thing.view']);
});

it('refuses a copy from or onto something that is no saved role, and writes nothing', function (Closure $source, Closure $copy): void {
    $saved = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $saved->givePermissionTo(Permission::findOrCreate('thing.view', 'web'));

    expect(fn () => app(RolePermissionWriter::class)->copy($source($saved), $copy($saved)))->toThrow(InvalidArgumentException::class)
        ->and(DB::table('role_has_permissions')->count())->toBe(1);
})->with([
    'a copy that was never saved' => [fn (Role $saved): Model => $saved, fn (): Model => new Role(['name' => 'copy', 'guard_name' => 'web'])],
    'a source that was never saved' => [fn (): Model => new Role(['name' => 'ghost', 'guard_name' => 'web']), fn (Role $saved): Model => $saved],
    'a copy that is a user' => [fn (Role $saved): Model => $saved, fn (): Model => User::create(['name' => 'U', 'email' => 'u@example.test'])],
    'a source that is a user' => [fn (): Model => User::create(['name' => 'U', 'email' => 'u@example.test']), fn (Role $saved): Model => $saved],
]);

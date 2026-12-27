<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Roles\PermissionRows;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The name column as a test's twin needs it. On a server the column
 * compares as the run's collation says. On SQLite a column of its own
 * stands in for that, as in WriterTest.php.
 */
function finProtectorRowsNameColumn(string $collation): void
{
    if (DB::getDriverName() !== 'sqlite') {
        return;
    }

    DB::statement('PRAGMA foreign_keys = OFF');
    DB::statement('DROP TABLE permissions');
    DB::statement('CREATE TABLE permissions (id integer primary key autoincrement, name varchar collate '.$collation.' not null, guard_name varchar not null, created_at datetime, updated_at datetime, unique(name, guard_name))');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

/**
 * Whether the database takes the two names for one row. Asked of the name
 * column itself, with a row that is taken back, and of nothing in the
 * package.
 */
function finProtectorRowsAreOneName(string $stored, string $other): bool
{
    DB::beginTransaction();

    try {
        DB::table('permissions')->insert(['name' => $stored, 'guard_name' => 'asked']);

        return DB::table('permissions')->where('guard_name', 'asked')->where('name', $other)->exists();
    } finally {
        DB::rollBack();
    }
}

/**
 * The ground of a case twin: a name column that takes two spellings that
 * differ by case for one name. Where the run's database tells them apart,
 * the test is skipped and says so.
 */
function finProtectorRowsFoldCase(): void
{
    finProtectorRowsNameColumn('nocase');

    if (! finProtectorRowsAreOneName('thing.view', 'Thing.View')) {
        test()->markTestSkipped('The name column of this database tells case apart.');
    }
}

/**
 * Another request creates the row of $name on $guard between the service's
 * read and its own insert: the row is written the moment the service has
 * looked for that name. WriterTest.php has the same helper under its own
 * name, and each of the two files has to run alone.
 */
function finProtectorRowsAnotherRequestCreates(string $name, string $guard): void
{
    $created = false;

    DB::listen(function (QueryExecuted $query) use (&$created, $name, $guard): void {
        if (! $created && str_starts_with(strtolower($query->sql), 'select') && in_array($name, $query->bindings, true)) {
            $created = true;
            DB::table('permissions')->insert(['name' => $name, 'guard_name' => $guard]);
        }
    });
}

/**
 * Writes down the first word of every statement sent from here on.
 *
 * @param  list<string>  $sent
 */
function finProtectorRowsRecordsStatements(array &$sent): void
{
    DB::listen(function (QueryExecuted $query) use (&$sent): void {
        $sent[] = strtolower((string) strtok(ltrim($query->sql), ' '));
    });
}

/**
 * Every permission row as "name@guard", in the order the rows were made.
 *
 * @return list<string>
 */
function finProtectorRowsStored(): array
{
    return DB::table('permissions')->orderBy('id')->get()->map(fn (object $row): string => $row->name.'@'.$row->guard_name)->all();
}

/**
 * A registrar that counts the resets asked of it. A service built on it
 * counts its own resets alone: spatie's model listeners ask the container's
 * registrar for theirs, once per saved row.
 */
function finProtectorRowsCountingRegistrar(): PermissionRegistrar
{
    return new class(app('cache')) extends PermissionRegistrar
    {
        public int $resets = 0;

        public function forgetCachedPermissions(): bool
        {
            $this->resets++;

            return parent::forgetCachedPermissions();
        }
    };
}

it('says the tables are ready, missing, or that there is no database, and throws for none of the three', function (): void {
    $rows = app(PermissionRows::class);

    expect($rows->state())->toBe([RowsState::Ready, null]);

    Schema::disableForeignKeyConstraints();

    foreach (['role_has_permissions', 'model_has_permissions', 'model_has_roles', 'permissions', 'roles'] as $table) {
        Schema::drop($table);
    }

    Schema::enableForeignKeyConstraints();

    expect($rows->state())->toBe([RowsState::NoTables, null]);

    // A host's permission model on a connection of its own, whose database is not there: a SQLite file at a path nothing is at. The path holds a line break, so the driver's message holds one too.
    config()->set('database.connections.gone', ['driver' => 'sqlite', 'database' => "/nonexistent/fin-protector\n    rows.sqlite", 'prefix' => '']);

    $elsewhere = new class extends Permission
    {
        protected $connection = 'gone';
    };

    app(PermissionRegistrar::class)->setPermissionClass($elsewhere::class);

    // What the driver says to the same question, asked here without the service.
    $says = null;

    try {
        $elsewhere->getConnection()->getSchemaBuilder()->hasTable($elsewhere->getTable());
    } catch (Throwable $thrown) {
        $says = $thrown->getMessage();
    }

    [$state, $reason] = $rows->state();

    expect($says)->toBeString()->toContain("\n")
        ->and($state)->toBe(RowsState::NoDatabase)
        ->and($reason)->toBe(trim((string) preg_replace('/\s+/', ' ', (string) $says)))
        ->and($reason)->not->toContain("\n")
        // The app's own connection is there and was not the one asked.
        ->and(DB::connection()->getName())->toBe('testing')
        ->and(DB::connection()->getSchemaBuilder()->hasTable('users'))->toBeTrue();
});

it('reads the rows of a guard by their stored name, and leaves another guard\'s rows out', function (): void {
    $onWeb = Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    Permission::create(['name' => 'thing.update', 'guard_name' => 'web']);
    Permission::create(['name' => 'thing.view', 'guard_name' => 'backoffice']);
    Permission::create(['name' => 'thing.delete', 'guard_name' => 'backoffice']);

    $read = app(PermissionRows::class)->read(['thing.view', 'thing.delete', 'thing.create'], 'web');

    expect(array_keys($read))->toBe(['thing.view'])
        ->and($read['thing.view']->getKey())->toBe($onWeb->getKey())
        ->and($read['thing.view']->getAttribute('guard_name'))->toBe('web')
        ->and($read['thing.view'])->toBeInstanceOf(Permission::class);
});

it('gives the key\'s own row, a row in another spelling, or none, as the database decides', function (): void {
    finProtectorRowsFoldCase();

    $stored = Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    Permission::create(['name' => 'thing.update', 'guard_name' => 'backoffice']);
    $rows = app(PermissionRows::class);

    $own = $rows->sameRow('thing.view', 'web');
    $twin = $rows->sameRow('Thing.View', 'web');

    expect($own?->getKey())->toBe($stored->getKey())
        ->and($own->getAttribute('name') === 'thing.view')->toBeTrue()
        // The database takes the other spelling for the same row and hands the row over as it is stored. Only the comparison in PHP says it is no row of the key's own.
        ->and($twin?->getKey())->toBe($stored->getKey())
        ->and($twin->getAttribute('name'))->toBe('thing.view')
        ->and($twin->getAttribute('name') === 'Thing.View')->toBeFalse()
        ->and($rows->sameRow('Thing.View', 'web', true)?->getKey())->toBe($stored->getKey())
        ->and($rows->sameRow('thing.create', 'web'))->toBeNull()
        // A row of that name on another guard is no row of this guard, in either spelling.
        ->and($rows->sameRow('thing.update', 'web'))->toBeNull()
        ->and($rows->sameRow('Thing.Update', 'web'))->toBeNull()
        ->and($rows->sameRow('thing.view', 'backoffice'))->toBeNull()
        // The bulk read hands the row over under its stored name as well, not under the key it was asked with.
        ->and(array_keys($rows->read(['Thing.View'], 'web')))->toBe(['thing.view']);
});

it('takes a trailing space for the same name where the column\'s collation does', function (): void {
    finProtectorRowsNameColumn('rtrim');

    // Asked of the database and not assumed. The column this test makes on SQLite pads, and so does utf8mb4_unicode_ci. utf8mb4_0900_ai_ci does not: there a trailing space is a second row, and the test holds that instead.
    $pads = finProtectorRowsAreOneName('thing.view', 'thing.view ');

    expect($pads)->toBe(DB::getDriverName() === 'sqlite' || DB::selectOne("select PAD_ATTRIBUTE as pad from information_schema.COLLATIONS where COLLATION_NAME = (select COLLATION_NAME from information_schema.COLUMNS where TABLE_SCHEMA = database() and TABLE_NAME = 'permissions' and COLUMN_NAME = 'name')")->pad === 'PAD SPACE');

    $stored = Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    $rows = app(PermissionRows::class);
    $found = $rows->sameRow('thing.view ', 'web');
    $looked = $rows->look(['thing.view '], 'web');
    $made = $rows->ensure(['thing.view '], 'web');

    if ($pads) {
        expect($found?->getKey())->toBe($stored->getKey())
            ->and($found->getAttribute('name'))->toBe('thing.view')
            ->and($looked)->toBe(['own' => [], 'due' => [], 'twins' => ['thing.view ' => 'thing.view']])
            ->and($made['created'])->toBe([])
            ->and($made['existed'])->toBe([])
            ->and($made['twins'])->toBe(['thing.view ' => 'thing.view'])
            ->and($made['rows']['thing.view ']->getKey())->toBe($stored->getKey())
            ->and(finProtectorRowsStored())->toBe(['thing.view@web']);
    } else {
        expect($found)->toBeNull()
            ->and($looked)->toBe(['own' => [], 'due' => ['thing.view '], 'twins' => []])
            ->and($made['created'])->toBe(['thing.view '])
            ->and($made['existed'])->toBe([])
            ->and($made['twins'])->toBe([])
            ->and($made['rows']['thing.view ']->getKey())->not->toBe($stored->getKey())
            ->and(finProtectorRowsStored())->toBe(['thing.view@web', 'thing.view @web']);
    }
});

it('looks without writing: the keys that have their own row with its id, the keys that are due, and the keys whose row is stored in another spelling', function (): void {
    finProtectorRowsFoldCase();

    $view = Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    Permission::create(['name' => 'Thing.Update', 'guard_name' => 'web']);
    Permission::create(['name' => 'thing.delete', 'guard_name' => 'backoffice']);
    $before = finProtectorRowsStored();
    $sent = [];
    finProtectorRowsRecordsStatements($sent);

    $looked = app(PermissionRows::class)->look(['thing.view', 'thing.update', 'thing.delete', 'thing.create'], 'web');
    $sentByTheLook = $sent;

    expect($looked)->toBe([
        'own' => ['thing.view' => $view->getKey()],
        'due' => ['thing.delete', 'thing.create'],
        'twins' => ['thing.update' => 'Thing.Update'],
    ])
        ->and(finProtectorRowsStored())->toBe($before)
        // The read of every key, which returns a row that is no key's own spelling, and then each of the three keys without a row of their own.
        ->and($sentByTheLook)->toBe(['select', 'select', 'select', 'select']);
});

it('finds the row in another spelling of a key whose twin is wanted too and has its own row', function (): void {
    finProtectorRowsFoldCase();

    // Every row the first read returns is some key's own spelling here, and one of the keys still has a stored twin.
    $view = Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    $before = finProtectorRowsStored();
    $sent = [];
    finProtectorRowsRecordsStatements($sent);

    $looked = app(PermissionRows::class)->look(['thing.view', 'Thing.View', 'thing.create'], 'web');
    $sentByTheLook = $sent;

    expect($looked)->toBe([
        'own' => ['thing.view' => $view->getKey()],
        'due' => ['thing.create'],
        'twins' => ['Thing.View' => 'thing.view'],
    ])
        ->and(finProtectorRowsStored())->toBe($before)
        // The read of every key, the read of the two without a row of their own, which finds one, and then each of the two.
        ->and($sentByTheLook)->toBe(['select', 'select', 'select', 'select']);
});

it('asks the database once where no key has a row, and once where every key has its own', function (): void {
    $rows = app(PermissionRows::class);
    $sent = [];
    finProtectorRowsRecordsStatements($sent);

    // No row at all: nothing is there to be a twin.
    $none = $rows->look(['thing.view', 'thing.update'], 'web');
    $sentForNone = $sent;

    Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    Permission::create(['name' => 'thing.update', 'guard_name' => 'web']);
    $sent = [];

    // Every key has its own row: no key is left to have a twin.
    $all = $rows->look(['thing.view', 'thing.update'], 'web');
    $sentForAll = $sent;
    $sent = [];

    $rows->look([], 'web');

    expect($sentForNone)->toBe(['select'])
        ->and($none)->toBe(['own' => [], 'due' => ['thing.view', 'thing.update'], 'twins' => []])
        ->and($sentForAll)->toBe(['select'])
        ->and(array_keys($all['own']))->toBe(['thing.view', 'thing.update'])
        ->and($all['due'])->toBe([])
        ->and($all['twins'])->toBe([])
        // No key, no question.
        ->and($sent)->toBe([]);
});

it('reads the keys without a row of their own once more where the other keys have theirs, and asks about none of them where that read finds no row', function (): void {
    Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    Permission::create(['name' => 'thing.update', 'guard_name' => 'web']);
    Permission::create(['name' => 'thing.delete', 'guard_name' => 'backoffice']);
    $sent = [];
    finProtectorRowsRecordsStatements($sent);

    // Every row the first read returns is some key's own spelling. That alone does not say that no other key is a twin of one of them, so the two keys without a row are read together, and no row answers.
    $looked = app(PermissionRows::class)->look(['thing.view', 'thing.update', 'thing.delete', 'thing.create'], 'web');

    expect($sent)->toBe(['select', 'select'])
        ->and(array_keys($looked['own']))->toBe(['thing.view', 'thing.update'])
        ->and($looked['due'])->toBe(['thing.delete', 'thing.create'])
        ->and($looked['twins'])->toBe([]);
});

it('creates the missing rows and maps every key to the row that answers for it, a twin\'s stored row included', function (): void {
    finProtectorRowsFoldCase();

    $view = Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    $update = Permission::create(['name' => 'Thing.Update', 'guard_name' => 'web']);

    $made = app(PermissionRows::class)->ensure(['thing.create', 'thing.view', 'thing.update', 'thing.delete'], 'web');

    expect(array_keys($made))->toBe(['rows', 'created', 'existed', 'twins'])
        // In the order the keys were handed over.
        ->and(array_keys($made['rows']))->toBe(['thing.create', 'thing.view', 'thing.update', 'thing.delete'])
        ->and($made['created'])->toBe(['thing.create', 'thing.delete'])
        ->and($made['existed'])->toBe(['thing.view'])
        ->and($made['twins'])->toBe(['thing.update' => 'Thing.Update'])
        ->and($made['rows']['thing.view']->getKey())->toBe($view->getKey())
        // The row the database takes for the key, as it is stored: what a role is given when the box is ticked.
        ->and($made['rows']['thing.update']->getKey())->toBe($update->getKey())
        ->and($made['rows']['thing.update']->getAttribute('name'))->toBe('Thing.Update')
        ->and($made['rows']['thing.create']->exists)->toBeTrue()
        ->and($made['rows']['thing.create']->getAttribute('name'))->toBe('thing.create')
        ->and($made['rows']['thing.create']->getAttribute('guard_name'))->toBe('web')
        ->and(finProtectorRowsStored())->toBe(['thing.view@web', 'Thing.Update@web', 'thing.create@web', 'thing.delete@web']);
});

it('sends one read for all the keys and one insert for each key without a row of its own, and nothing for no keys', function (): void {
    Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    $rows = app(PermissionRows::class);
    $sent = [];
    finProtectorRowsRecordsStatements($sent);

    $none = $rows->ensure([], 'web');
    $rows->read([], 'web');
    $sentForNoKeys = $sent;

    $rows->ensure(['thing.view', 'thing.update', 'thing.delete'], 'web');

    expect($none)->toBe(['rows' => [], 'created' => [], 'existed' => [], 'twins' => []])
        ->and($sentForNoKeys)->toBe([])
        // What the editor's save sent for its rows before the service had them.
        ->and($sent)->toBe(['select', 'insert', 'insert']);
});

it('tries to create a key once when it is wanted twice', function (): void {
    $attempts = [];

    Permission::creating(function (Permission $permission) use (&$attempts): void {
        $attempts[] = $permission->name;
    });

    $made = app(PermissionRows::class)->ensure(['thing.update', 'thing.view', 'thing.update'], 'web');

    // A second try would be an insert the database refuses, for a row the first try made.
    expect($attempts)->toBe(['thing.update', 'thing.view'])
        ->and($made['created'])->toBe(['thing.update', 'thing.view'])
        ->and($made['existed'])->toBe([])
        ->and(array_keys($made['rows']))->toBe(['thing.update', 'thing.view'])
        ->and(finProtectorRowsStored())->toBe(['thing.update@web', 'thing.view@web']);
});

it('leaves a row of the same name on another guard alone and makes one on this guard', function (): void {
    $onWeb = Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);

    $made = app(PermissionRows::class)->ensure(['thing.view'], 'backoffice');

    expect($made['created'])->toBe(['thing.view'])
        ->and($made['existed'])->toBe([])
        ->and($made['twins'])->toBe([])
        ->and($made['rows']['thing.view']->getKey())->not->toBe($onWeb->getKey())
        ->and($made['rows']['thing.view']->getAttribute('guard_name'))->toBe('backoffice')
        ->and(finProtectorRowsStored())->toBe(['thing.view@web', 'thing.view@backoffice']);
});

it('reports a row another request created a moment ago as existing, and not as created', function (): void {
    // A row of that name on another guard, made first: the row found after the refusal has to be this guard's.
    $onBackoffice = Permission::create(['name' => 'thing.view', 'guard_name' => 'backoffice']);
    finProtectorRowsAnotherRequestCreates('thing.view', 'web');

    $made = app(PermissionRows::class)->ensure(['thing.view', 'thing.update'], 'web');

    expect($made['created'])->toBe(['thing.update'])
        ->and($made['existed'])->toBe(['thing.view'])
        ->and($made['twins'])->toBe([])
        ->and($made['rows']['thing.view']->getAttribute('name'))->toBe('thing.view')
        ->and($made['rows']['thing.view']->getAttribute('guard_name'))->toBe('web')
        ->and($made['rows']['thing.view']->getKey())->not->toBe($onBackoffice->getKey())
        ->and(finProtectorRowsStored())->toBe(['thing.view@backoffice', 'thing.view@web', 'thing.update@web']);
});

it('takes back what a listener wrote for an insert the database refused, and keeps what it wrote for the others', function (): void {
    finProtectorRowsAnotherRequestCreates('thing.view', 'web');

    // A host's own listener that writes when a permission is about to be created.
    Permission::creating(fn (Permission $permission) => Thing::create(['name' => 'Creating '.$permission->name]));

    // Inside a transaction of the caller's, as the editor's save has one: the refused insert goes alone.
    $made = DB::transaction(fn (): array => app(PermissionRows::class)->ensure(['thing.view', 'thing.update'], 'web'));

    expect($made['created'])->toBe(['thing.update'])
        ->and($made['existed'])->toBe(['thing.view'])
        ->and(Thing::query()->pluck('name')->all())->toBe(['Creating thing.update'])
        ->and(finProtectorRowsStored())->toBe(['thing.view@web', 'thing.update@web']);
});

it('never reports a row in another spelling as existing', function (): void {
    finProtectorRowsFoldCase();

    Permission::create(['name' => 'Thing.View', 'guard_name' => 'web']);
    $rows = app(PermissionRows::class);

    $made = $rows->ensure(['thing.view'], 'web');
    // Two new keys that are one name for the database: the first is created, the second is its twin.
    $both = $rows->ensure(['Thing.Create', 'thing.create'], 'web');
    $all = $rows->create(['web' => ['thing.view', 'thing.update', 'Thing.View']]);

    expect($made['existed'])->toBe([])
        ->and($made['created'])->toBe([])
        ->and($made['twins'])->toBe(['thing.view' => 'Thing.View'])
        ->and($both['created'])->toBe(['Thing.Create'])
        ->and($both['existed'])->toBe([])
        ->and($both['twins'])->toBe(['thing.create' => 'Thing.Create'])
        ->and($both['rows']['thing.create']->getKey())->toBe($both['rows']['Thing.Create']->getKey())
        ->and($all)->toBe(['web' => ['created' => ['thing.update'], 'existed' => ['Thing.View'], 'twins' => ['thing.view' => 'Thing.View']]])
        ->and(finProtectorRowsStored())->toBe(['Thing.View@web', 'Thing.Create@web', 'thing.update@web']);
});

it('opens no transaction of its own around the rows and asks for no reset: both are the caller\'s', function (): void {
    $counting = finProtectorRowsCountingRegistrar();
    $rows = new PermissionRows($counting);

    DB::beginTransaction();
    $made = $rows->ensure(['thing.view', 'thing.update'], 'web');
    DB::rollBack();

    // The caller's rollback takes the rows with it, and no reset was asked for before or after.
    expect($made['created'])->toBe(['thing.view', 'thing.update'])
        ->and(finProtectorRowsStored())->toBe([])
        ->and($counting->resets)->toBe(0);

    $rows->ensure(['thing.view'], 'web');

    expect(finProtectorRowsStored())->toBe(['thing.view@web'])
        ->and($counting->resets)->toBe(0);
});

it('writes the rows of every guard in one transaction: a failure on the second guard leaves no row of the first', function (): void {
    Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    $counting = finProtectorRowsCountingRegistrar();

    // A host's listener that fails on a later insert, as a failing trigger of the host's would.
    Permission::creating(function (Permission $permission): void {
        if ($permission->guard_name === 'backoffice' && $permission->name === 'thing.delete') {
            throw new RuntimeException('refused');
        }
    });

    expect(fn () => (new PermissionRows($counting))->create(['web' => ['thing.view', 'thing.update'], 'backoffice' => ['thing.update', 'thing.delete']]))
        ->toThrow(RuntimeException::class, 'refused');

    expect(finProtectorRowsStored())->toBe(['thing.view@web'])
        // Nothing was committed, so nothing was reset.
        ->and($counting->resets)->toBe(0);
});

it('resets spatie\'s cache once after the commit, and not when the transaction rolls back', function (): void {
    $counting = finProtectorRowsCountingRegistrar();
    $rows = new PermissionRows($counting);

    DB::beginTransaction();
    $made = $rows->create(['web' => ['thing.view', 'thing.update'], 'backoffice' => ['thing.view']]);
    $resetsBeforeCommit = $counting->resets;
    DB::commit();

    expect($made)->toBe([
        'web' => ['created' => ['thing.view', 'thing.update'], 'existed' => [], 'twins' => []],
        'backoffice' => ['created' => ['thing.view'], 'existed' => [], 'twins' => []],
    ])
        ->and($resetsBeforeCommit)->toBe(0)
        // Three rows on two guards, one reset.
        ->and($counting->resets)->toBe(1);

    DB::beginTransaction();
    $rows->create(['web' => ['thing.delete']]);
    DB::rollBack();

    expect($counting->resets)->toBe(1)
        ->and(finProtectorRowsStored())->toBe(['thing.view@web', 'thing.update@web', 'thing.view@backoffice']);

    // With no transaction around it the service's own commit is the commit.
    $again = $rows->create(['web' => ['thing.view', 'thing.delete']]);

    expect($again)->toBe(['web' => ['created' => ['thing.delete'], 'existed' => ['thing.view'], 'twins' => []]])
        ->and($counting->resets)->toBe(2);

    // And on the container's own registrar, as WriterTest.php holds it for a save: what another reader cached before the commit is gone after it.
    $registrar = app(PermissionRegistrar::class);

    DB::beginTransaction();
    app(PermissionRows::class)->create(['web' => ['thing.create']]);
    $registrar->getPermissions();
    $warmBeforeCommit = $registrar->getCacheRepository()->has($registrar->cacheKey);
    DB::commit();

    expect($warmBeforeCommit)->toBeTrue()
        ->and($registrar->getCacheRepository()->has($registrar->cacheKey))->toBeFalse();

    DB::beginTransaction();
    app(PermissionRows::class)->create(['web' => ['thing.restore']]);
    $registrar->getPermissions();
    DB::rollBack();

    expect($registrar->getCacheRepository()->has($registrar->cacheKey))->toBeTrue()
        ->and(Permission::query()->where('name', 'thing.restore')->exists())->toBeFalse();
});

it('throws the database\'s refusal on where an insert is refused and no row is found', function (): void {
    Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    $onMysql = DB::getDriverName() === 'mysql';

    // A unique index over the start of the name, as a column shorter than the key leaves it where the server cuts a name: the insert is refused, and no row of that name is there to find.
    DB::statement($onMysql
        ? 'CREATE UNIQUE INDEX fin_protector_rows_start ON permissions (name(5), guard_name)'
        : 'CREATE UNIQUE INDEX fin_protector_rows_start ON permissions (substr(name, 1, 5), guard_name)');

    try {
        $rows = app(PermissionRows::class);

        expect(fn () => $rows->ensure(['thing.update'], 'web'))->toThrow(UniqueConstraintViolationException::class)
            // The caller turns it into a reason. The run's other rows go with it.
            ->and(fn () => $rows->create(['web' => ['other.view', 'thing.update']]))->toThrow(UniqueConstraintViolationException::class);
    } finally {
        // A server keeps the index after the test, where in-memory SQLite is gone with it.
        DB::statement($onMysql ? 'DROP INDEX fin_protector_rows_start ON permissions' : 'DROP INDEX IF EXISTS fin_protector_rows_start');
    }

    expect(finProtectorRowsStored())->toBe(['thing.view@web']);
});

it('has no way to delete or change a row', function (): void {
    $class = new ReflectionClass(PermissionRows::class);
    $methods = [];

    foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (! $method->isConstructor()) {
            $methods[] = $method->getName();
        }
    }

    expect($methods)->toBe(['state', 'read', 'sameRow', 'look', 'all', 'ensure', 'create']);

    // The source as text, comments included: none of the calls that take a row away, change one, or make one past the service's own insert.
    $source = (string) file_get_contents((string) $class->getFileName());

    foreach (['delete(', 'destroy(', 'truncate(', 'update(', 'upsert(', 'save(', 'insertOrIgnore(', 'firstOrCreate(', 'updateOrCreate(', 'findOrCreate(', 'withoutEvents('] as $call) {
        expect(str_contains($source, $call))->toBeFalse($call);
    }
});

it('tells an accent twin and a twin of ß and ss from the key\'s own row on a collation that folds them', function (): void {
    if (! finProtectorRowsAreOneName('post.view', 'póst.view') || ! finProtectorRowsAreOneName('strasse.view', 'straße.view')) {
        $this->markTestSkipped('needs MySQL with a collation that folds accents');
    }

    $post = Permission::create(['name' => 'post.view', 'guard_name' => 'web']);
    $street = Permission::create(['name' => 'strasse.view', 'guard_name' => 'web']);
    $rows = app(PermissionRows::class);

    $accent = $rows->sameRow('póst.view', 'web');
    $sharp = $rows->sameRow('straße.view', 'web');
    $looked = $rows->look(['post.view', 'póst.view', 'straße.view', 'post.create'], 'web');
    // Two new keys that are one name for the database, among them: the first is created, the second is its twin.
    $made = $rows->ensure(['póst.view', 'straße.view', 'post.view', 'résumé.view', 'resume.view'], 'web');

    expect($accent?->getKey())->toBe($post->getKey())
        ->and($accent->getAttribute('name'))->toBe('post.view')
        ->and($sharp?->getKey())->toBe($street->getKey())
        ->and($sharp->getAttribute('name'))->toBe('strasse.view')
        ->and($looked)->toBe([
            'own' => ['post.view' => $post->getKey()],
            'due' => ['post.create'],
            'twins' => ['póst.view' => 'post.view', 'straße.view' => 'strasse.view'],
        ])
        ->and($made['created'])->toBe(['résumé.view'])
        ->and($made['existed'])->toBe(['post.view'])
        ->and($made['twins'])->toBe(['póst.view' => 'post.view', 'straße.view' => 'strasse.view', 'resume.view' => 'résumé.view'])
        ->and($made['rows']['straße.view']->getKey())->toBe($street->getKey())
        ->and($made['rows']['póst.view']->getKey())->toBe($post->getKey())
        ->and(finProtectorRowsStored())->toBe(['post.view@web', 'strasse.view@web', 'résumé.view@web']);
})->skip(fn (): bool => getenv('FIN_PROTECTOR_TEST_DB') !== 'mysql', 'needs MySQL with a collation that folds accents');

it('gives every row of a guard with its id, its name and how many roles hold it, in the order of the ids', function (): void {
    $view = Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    $update = Permission::create(['name' => 'thing.update', 'guard_name' => 'web']);
    $onApi = Permission::create(['name' => 'thing.view', 'guard_name' => 'api']);
    $delete = Permission::create(['name' => 'thing.delete', 'guard_name' => 'web']);

    Role::create(['name' => 'editor', 'guard_name' => 'web'])->permissions()->attach([$view->getKey(), $update->getKey()]);
    Role::create(['name' => 'author', 'guard_name' => 'web'])->permissions()->attach([$view->getKey()]);
    Role::create(['name' => 'client', 'guard_name' => 'api'])->permissions()->attach([$onApi->getKey()]);

    $rows = app(PermissionRows::class);

    expect($rows->all('web'))->toBe([
        ['id' => $view->getKey(), 'name' => 'thing.view', 'roles' => 2],
        ['id' => $update->getKey(), 'name' => 'thing.update', 'roles' => 1],
        ['id' => $delete->getKey(), 'name' => 'thing.delete', 'roles' => 0],
    ])
        ->and($rows->all('api'))->toBe([['id' => $onApi->getKey(), 'name' => 'thing.view', 'roles' => 1]]);
});

it('gives each name as it is stored', function (): void {
    foreach (['ViewAny:Invoice', 'INVOICE.VIEW', 'résumé.view', '10'] as $name) {
        Permission::create(['name' => $name, 'guard_name' => 'web']);
    }

    expect(array_column(app(PermissionRows::class)->all('web'), 'name'))->toBe(['ViewAny:Invoice', 'INVOICE.VIEW', 'résumé.view', '10']);
});

it('asks for all rows in one select, whatever their number', function (): void {
    foreach (['thing.view', 'thing.update', 'thing.delete'] as $name) {
        Permission::create(['name' => $name, 'guard_name' => 'web']);
    }

    $rows = app(PermissionRows::class);
    $sent = [];
    finProtectorRowsRecordsStatements($sent);

    $three = $rows->all('web');
    $sentForThree = $sent;
    $sent = [];
    $none = $rows->all('backoffice');

    expect($three)->toHaveCount(3)
        ->and($sentForThree)->toBe(['select'])
        ->and($none)->toBe([])
        ->and($sent)->toBe(['select']);
});

it('does not ask spatie\'s cached permissions for the rows, and leaves them unloaded', function (): void {
    Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);

    $registrar = app(PermissionRegistrar::class);
    $registrar->forgetCachedPermissions();
    $registrar->clearPermissionsCollection();
    $loaded = new ReflectionProperty(PermissionRegistrar::class, 'permissions');

    expect($loaded->getValue($registrar))->toBeNull()
        ->and(app(PermissionRows::class)->all('web'))->toHaveCount(1)
        ->and($loaded->getValue($registrar))->toBeNull()
        ->and($registrar->getCacheRepository()->has($registrar->cacheKey))->toBeFalse();
});

it('asks the host\'s own permission model for the rows', function (): void {
    Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    Permission::create(['name' => 'hidden.view', 'guard_name' => 'web']);

    // A host's model with a scope of its own on every query.
    $own = new class extends Permission
    {
        public function newQuery()
        {
            return parent::newQuery()->where('name', 'not like', 'hidden.%');
        }
    };

    app(PermissionRegistrar::class)->setPermissionClass($own::class);

    expect(array_column(app(PermissionRows::class)->all('web'), 'name'))->toBe(['thing.view']);
});

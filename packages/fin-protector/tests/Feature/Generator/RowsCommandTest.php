<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Commands\GenerateCommand;
use FinityLabs\FinProtector\Data\PolicyReport;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Roles\PermissionRows;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\AnnualSummary;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\RenamingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The deploy run, fin-protector:generate --rows, on a host tree: the rows
 * it creates, what it prints and how it exits, and that it neither reads
 * nor writes a policy file.
 *
 * A run is read through finProtectorGenerate(). Where a test lists every
 * line of a run, the row run's whole output is its subject: the run prints
 * row lines and its closing sentence, and nothing about a file.
 *
 * That no policy is read is held by what PHP loaded. A tree's root
 * namespace is used once, so a policy class of the tree is declared only
 * if this test's own run loaded it.
 */

/**
 * The keys of the resources of the models named, as the config's default
 * format builds them, in the order a guard is offered them.
 *
 * @return list<string>
 */
function finProtectorRowRunKeys(string ...$models): array
{
    $keys = [];

    foreach ($models as $model) {
        foreach (['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'] as $ability) {
            $keys[] = $model.'.'.$ability;
        }
    }

    sort($keys, SORT_STRING);

    return $keys;
}

/**
 * Every permission row as "name@guard", in the order the rows were made.
 *
 * @return list<string>
 */
function finProtectorRowRunStored(): array
{
    return DB::table('permissions')->orderBy('id')->get()->map(fn (object $row): string => $row->name.'@'.$row->guard_name)->all();
}

/**
 * What a run printed as one line of text, with every gap closed to one
 * blank: a long sentence may be laid out over more than one line.
 */
function finProtectorRowRunFlat(string $printed): string
{
    return trim((string) preg_replace('/\s+/', ' ', $printed));
}

/**
 * The ground of a case twin: a name column that takes two spellings that
 * differ by case for one name. On SQLite a column of its own stands in for
 * a server's collation, as in WriterTest.php. Where the run's database
 * tells the two apart, the test is skipped and says so.
 */
function finProtectorRowRunFoldsCase(): void
{
    if (DB::getDriverName() === 'sqlite') {
        DB::statement('PRAGMA foreign_keys = OFF');
        DB::statement('DROP TABLE permissions');
        DB::statement('CREATE TABLE permissions (id integer primary key autoincrement, name varchar collate nocase not null, guard_name varchar not null, created_at datetime, updated_at datetime, unique(name, guard_name))');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    DB::beginTransaction();

    try {
        DB::table('permissions')->insert(['name' => 'thing.view', 'guard_name' => 'asked']);

        $folds = DB::table('permissions')->where('guard_name', 'asked')->where('name', 'Thing.View')->exists();
    } finally {
        DB::rollBack();
    }

    if (! $folds) {
        test()->markTestSkipped('The name column of this database tells case apart.');
    }
}

/**
 * Spatie's five tables are gone, as before the host migrated.
 */
function finProtectorRowRunDropsTheTables(): void
{
    Schema::disableForeignKeyConstraints();

    foreach (['role_has_permissions', 'model_has_permissions', 'model_has_roles', 'permissions', 'roles'] as $table) {
        Schema::drop($table);
    }

    Schema::enableForeignKeyConstraints();
}

/**
 * A host's permission model on a connection whose database is not there: a
 * SQLite file at a path nothing is at. The path holds a line break, so the
 * driver's message holds one too.
 */
function finProtectorRowRunLosesTheDatabase(): void
{
    config()->set('database.connections.gone', ['driver' => 'sqlite', 'database' => "/nonexistent/fin-protector\n    rows.sqlite", 'prefix' => '']);

    $elsewhere = new class extends Permission
    {
        protected $connection = 'gone';
    };

    app(PermissionRegistrar::class)->setPermissionClass($elsewhere::class);
}

/**
 * A host with two resource models and a policy for each: the post's where
 * Laravel finds it by name, the order's elsewhere in the app, registered as
 * a provider would.
 *
 * @return array{0: HostTree, 1: array<string, string>} the tree, and each policy's class with its file
 */
function finProtectorRowRunHostWithPolicies(): array
{
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post);
    $tree->resource($order);

    $byName = $tree->root.'Policies\\PostPolicy';
    $registered = $tree->root.'Rules\\OrderRules';

    $policies = [
        $byName => $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($byName, finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class])),
        $registered => $tree->policy('Rules\\OrderRules', finProtectorPolicyCode($registered, finProtectorMethods(['viewAny' => 'order.viewAny']), [User::class])),
    ];

    Gate::policy($order, $registered);

    return [$tree, $policies];
}

/**
 * The policy classes of the tree that PHP has declared, and the policy
 * files of the tree that PHP has included.
 *
 * @param  array<string, string>  $policies  class => file
 *
 * @return array{0: list<string>, 1: list<string>}
 */
function finProtectorRowRunLoaded(array $policies): array
{
    $included = array_map(fn (string $file): string => (string) realpath($file), get_included_files());

    return [
        array_values(array_filter(array_keys($policies), fn (string $class): bool => class_exists($class, false))),
        array_values(array_filter(array_values($policies), fn (string $file): bool => in_array((string) realpath($file), $included, true))),
    ];
}

it('has the option --rows, which takes no value and says what it does', function (): void {
    $definition = Artisan::all()['fin-protector:generate']->getDefinition();

    expect($definition->hasOption('rows'))->toBeTrue()
        ->and($definition->getOption('rows')->acceptValue())->toBeFalse()
        ->and($definition->getOption('rows')->getDescription())->toBe('Create the missing permission rows; reads and writes no policy file')
        ->and(array_keys($definition->getArguments()))->toBe(['name']);
});

it('creates the missing rows and prints one line per guard with the count', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);
    $tree->resource($tree->model('Models\\Order'));
    $tree->resource($post, panel: 'counter');

    Permission::create(['name' => 'post.view', 'guard_name' => 'web']);

    [$exit, $lines] = finProtectorGenerate(['--rows' => true]);

    $stored = finProtectorRowRunStored();
    sort($stored, SORT_STRING);

    $expected = [
        ...array_map(fn (string $key): string => $key.'@web', finProtectorRowRunKeys('order', 'post')),
        ...array_map(fn (string $key): string => $key.'@counter', finProtectorRowRunKeys('post')),
    ];
    sort($expected, SORT_STRING);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Rows web 11 created',
            'Rows counter 6 created',
            '17 rows created.',
        ])
        // One row per key for the guard of each panel that offers it, and none anywhere else.
        ->and($stored)->toBe($expected);
});

it('lists each created key under -v', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    Permission::create(['name' => 'post.view', 'guard_name' => 'web']);

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Rows web 5 created',
            'Row post.create created on web',
            'Row post.delete created on web',
            'Row post.deleteAny created on web',
            'Row post.update created on web',
            'Row post.viewAny created on web',
            // A guard with nothing to create is a line only here.
            'Rows counter nothing to create',
            '5 rows created.',
        ]);
});

it('creates nothing on a second run and says so in one plain line', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    expect(finProtectorGenerate(['--rows' => true])[0])->toBe(0);

    $stored = finProtectorRowRunStored();

    [$exit, $lines] = finProtectorGenerate(['--rows' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['No rows to create.'])
        ->and(finProtectorRowRunStored())->toBe($stored)
        ->and($stored)->toHaveCount(6);

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Rows web nothing to create',
            'Rows counter nothing to create',
            'No rows to create.',
        ])
        ->and(finProtectorRowRunStored())->toBe($stored);

    // The run that asked for more does not make the next one say more.
    expect(finProtectorGenerate(['--rows' => true])[1])->toBe(['No rows to create.']);
});

it('never deletes or changes a row', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    // A key's own row, a row no key matches, and a row of a key's name on a guard no panel is on, each written long ago.
    foreach ([['post.view', 'web'], ['legacy.export', 'web'], ['post.update', 'api']] as [$name, $guard]) {
        DB::table('permissions')->insert(['name' => $name, 'guard_name' => $guard, 'created_at' => '2020-01-02 03:04:05', 'updated_at' => '2020-01-02 03:04:05']);
    }

    $rows = fn (): array => DB::table('permissions')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
    $before = $rows();

    [$exit, $lines] = finProtectorGenerate(['--rows' => true]);

    $after = $rows();

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 5 created', '1 row that nothing declares: php artisan fin-protector:check -v lists them.', '5 rows created.'])
        ->and($before)->toHaveCount(3)
        // The rows before the run are the first rows after it, each as it was.
        ->and(array_slice($after, 0, 3))->toBe($before)
        ->and($after)->toHaveCount(8);

    finProtectorGenerate(['--rows' => true]);

    expect($rows())->toBe($after);
});

it('reads no policy file', function (): void {
    [$tree, $policies] = finProtectorRowRunHostWithPolicies();

    expect(finProtectorRowRunLoaded($policies))->toBe([[], []]);

    [$exit, $lines] = finProtectorGenerate(['--rows' => true]);

    // Neither policy class is declared and neither file was included, and the rows of both models are there.
    expect(finProtectorRowRunLoaded($policies))->toBe([[], []])
        ->and($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 12 created', '12 rows created.'])
        ->and(array_map(fn (string $row): string => substr($row, 0, -4), finProtectorRowRunStored()))->toBe(finProtectorRowRunKeys('order', 'post'));

    finProtectorNewProcess($tree);

    // A run that writes files reads its policies, so the check above can see a load.
    expect(finProtectorGenerate(['--dry-run' => true])[0])->toBe(0)
        ->and(finProtectorRowRunLoaded($policies))->toBe([array_keys($policies), array_values($policies)]);
});

it('reads no policy file in a named run either', function (): void {
    [$tree, $policies] = finProtectorRowRunHostWithPolicies();

    [$exit, $lines] = finProtectorGenerate(['name' => ['Post'], '--rows' => true]);

    expect(finProtectorRowRunLoaded($policies))->toBe([[], []])
        ->and($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 6 created', '6 rows created.'])
        // The rows of the named model alone.
        ->and(array_map(fn (string $row): string => substr($row, 0, -4), finProtectorRowRunStored()))->toBe(finProtectorRowRunKeys('post'));

    // A name that stands for nothing is found out without a policy being read, too.
    expect(finProtectorGenerate(['name' => ['Nope'], '--rows' => true])[0])->toBe(2)
        ->and(finProtectorRowRunLoaded($policies))->toBe([[], []]);

    finProtectorNewProcess($tree);

    expect(finProtectorGenerate(['name' => ['Post'], '--dry-run' => true])[0])->toBe(0)
        ->and(finProtectorRowRunLoaded($policies)[0])->toContain(array_keys($policies)[0]);
});

it('leaves the scoped registry as it is', function (): void {
    [, $policies] = finProtectorRowRunHostWithPolicies();

    $scoped = app(PermissionRegistry::class);
    $tree = app(PermissionTree::class);
    $entities = $scoped->entities();
    $offered = $tree->offered('web');

    expect($entities)->toHaveCount(2)
        ->and($entities[0]->policy)->toBeInstanceOf(PolicyReport::class)
        ->and($entities[0]->policy->policy)->toBe(array_keys($policies)[0])
        ->and($entities[1]->policy->policy)->toBe(array_keys($policies)[1]);

    expect(finProtectorGenerate(['--rows' => true])[0])->toBe(0)
        ->and(finProtectorGenerate(['name' => ['Post'], '--rows' => true])[0])->toBe(0);

    // The same objects, with what they had built: nothing was bound over them and nothing was forgotten.
    expect(app(PermissionRegistry::class))->toBe($scoped)
        ->and(FinProtector::getFacadeRoot())->toBe($scoped)
        ->and(app(PermissionTree::class))->toBe($tree)
        ->and($scoped->entities())->toBe($entities)
        ->and($scoped->entities()[0]->policy)->toBeInstanceOf(PolicyReport::class)
        ->and($tree->offered('web'))->toBe($offered)
        ->and($offered)->toBe(finProtectorRowRunKeys('order', 'post'));

    // A registry read for the first time after a row run asks its policies, as ever.
    $scoped->forget();

    expect($scoped->entities()[1]->policy)->toBeInstanceOf(PolicyReport::class)
        ->and($scoped->entities()[1]->policy->policy)->toBe(array_keys($policies)[1])
        ->and(app(PermissionTree::class)->offered('web'))->toBe($offered);
});

it('writes no policy file and starts no process', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    Process::fake(['*' => static fn () => Process::result('')]);

    $dry = finProtectorGenerate(['--rows' => true, '--dry-run' => true]);

    // A policy at the place Laravel looks, which does not parse. A run that writes files stops at it.
    $tree->policy('Policies\\PostPolicy', "<?php\n\nnamespace {$tree->root}Policies;\n\nclass PostPolicy\n{\n    public function viewAny(: bool\n}\n");

    $before = $tree->hash();

    [$exit, $lines, $printed] = finProtectorGenerate(['--rows' => true, '--dry-run' => true]);

    expect([$exit, $lines])->toBe([$dry[0], $dry[1]])
        ->and($lines)->toBe(['Rows web 6 would be created', 'Dry run: no row was created.', '6 rows to create.']);

    [$exit, $lines, $ran] = finProtectorGenerate(['--rows' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 6 created', '6 rows created.'])
        ->and($tree->hash())->toBe($before);

    // Nothing about a file, in either run.
    foreach (['Created', 'Added', 'Kept', 'Skipped', 'Registered', 'models:', 'model:', 'Policy'] as $word) {
        expect($printed.$ran)->not->toContain($word);
    }

    Process::assertNothingRan();
});

it('runs while the command is prohibited', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    GenerateCommand::prohibit();

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 6 would be created', 'Dry run: no row was created.', '6 rows to create.']);

    [$exit, $lines] = finProtectorGenerate(['--rows' => true]);

    // The row run's own lines and no other: Laravel's warning is not printed.
    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 6 created', '6 rows created.'])
        ->and(finProtectorRowRunStored())->toHaveCount(6);
});

it('runs in production', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    Process::fake(['*' => static fn () => Process::result('')]);

    $before = $tree->hash();

    $this->app['env'] = 'production';

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 6 would be created', 'Dry run: no row was created.', '6 rows to create.'])
        ->and(finProtectorRowRunStored())->toBe([]);

    [$exit, $lines] = finProtectorGenerate(['--rows' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 6 created', '6 rows created.'])
        ->and(finProtectorRowRunStored())->toHaveCount(6)
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('still stops the file-writing run when prohibited, and that run creates no row', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    Process::fake(['*' => static fn () => Process::result('')]);

    $before = $tree->hash();

    GenerateCommand::prohibit();

    foreach ([[], ['--dry-run' => true], ['name' => ['Post']], ['name' => ['Post'], '--force' => true]] as $parameters) {
        [$exit, $lines] = finProtectorGenerate($parameters);

        expect($exit)->toBe(1)
            ->and(array_values(array_filter($lines, static fn (string $line): bool => preg_match('/^(Rows?|Twin|Refused|Created|Would|Kept|Skipped|Nothing|No rows|\d+ (rows?|models?))\b/', $line) === 1)))->toBe([]);
    }

    expect(finProtectorRowRunStored())->toBe([])
        ->and($tree->hash())->toBe($before);

    // The same switch, still on, does not stop the row run. The run that writes files stays stopped after it.
    expect(finProtectorGenerate(['--rows' => true])[1])->toBe(['Rows web 6 created', '6 rows created.'])
        ->and(finProtectorGenerate()[0])->toBe(1)
        ->and(finProtectorRowRunStored())->toHaveCount(6)
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('refuses --rows with --force before anything is read, with exit 2', function (): void {
    $tree = HostTree::make();

    // A host's own discovery that counts how often it is asked: every registry reads through it.
    config()->set('fin-protector.resolvers.discovery', RenamingDiscovery::class);

    $tree->resource($tree->model('Models\\Post'));

    RenamingDiscovery::$runs = 0;

    $sent = [];

    DB::listen(function (QueryExecuted $query) use (&$sent): void {
        $sent[] = $query->sql;
    });

    // With a name that stands for nothing, in a dry run, and while the command is prohibited: the two options are looked at first.
    foreach ([[], ['name' => ['Post']], ['name' => ['Nope']], ['--dry-run' => true]] as $parameters) {
        [$exit, $lines, $printed] = finProtectorGenerate([...$parameters, '--rows' => true, '--force' => true]);

        expect($exit)->toBe(2)
            ->and($printed)->toContain('--rows cannot be combined with --force: --force is about methods.')
            ->and($lines)->toHaveCount(1);
    }

    GenerateCommand::prohibit();

    [$exit, $lines, $printed] = finProtectorGenerate(['--rows' => true, '--force' => true]);

    expect($exit)->toBe(2)
        ->and($printed)->toContain('--rows cannot be combined with --force: --force is about methods.')
        ->and($lines)->toHaveCount(1)
        ->and(RenamingDiscovery::$runs)->toBe(0)
        ->and($sent)->toBe([])
        ->and(finProtectorRowRunStored())->toBe([]);
});

it('prints what --rows --dry-run would create and creates nothing, with exit 0', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');

    Permission::create(['name' => 'post.view', 'guard_name' => 'web']);

    $sent = [];

    DB::listen(function (QueryExecuted $query) use (&$sent): void {
        $sent[] = strtolower((string) strtok(ltrim($query->sql), ' '));
    });

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Rows web 5 would be created',
            'Rows counter 6 would be created',
            'Dry run: no row was created.',
            '11 rows to create.',
        ])
        // It read, and it wrote nothing.
        ->and(array_values(array_unique($sent)))->toBe(['select'])
        ->and(finProtectorRowRunStored())->toBe(['post.view@web']);

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '--dry-run' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and(array_slice($lines, 0, 3))->toBe([
            'Rows web 5 would be created',
            'Row post.create would be created on web',
            'Row post.delete would be created on web',
        ])
        ->and($lines)->toContain('Row post.viewAny would be created on counter')
        ->and($lines)->toHaveCount(15)
        ->and(finProtectorRowRunStored())->toBe(['post.view@web']);

    // The real run makes what the dry run named.
    expect(finProtectorGenerate(['--rows' => true])[1])->toBe(['Rows web 5 created', 'Rows counter 6 created', '11 rows created.'])
        ->and(finProtectorGenerate(['--rows' => true, '--dry-run' => true])[1])->toBe(['No rows to create.']);
});

it('makes only the named models\' rows', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    config()->set('fin-protector.custom', ['reports.export' => []]);

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');

    $orders = $tree->resource($order);

    [$exit, $lines] = finProtectorGenerate(['name' => ['Post'], '--rows' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 6 created', 'Rows counter 6 created', '12 rows created.'])
        ->and(DB::table('permissions')->where('name', 'not like', 'post.%')->count())->toBe(0);

    // A resource names its model, by its full or its short class name.
    foreach ([[$orders, '--dry-run'], ['OrderResource', '--dry-run'], [$order, null]] as [$name, $option]) {
        [$exit, $lines] = finProtectorGenerate(['name' => [$name], '--rows' => true, ...($option === null ? [] : [$option => true])]);

        expect($exit)->toBe(0)
            ->and($lines)->toBe($option === null ? ['Rows web 6 created', '6 rows created.'] : ['Rows web 6 would be created', 'Dry run: no row was created.', '6 rows to create.']);
    }

    // The custom key belongs to no model: only a run with no name makes its rows.
    expect(DB::table('permissions')->where('name', 'reports.export')->count())->toBe(0)
        ->and(finProtectorGenerate(['name' => ['Post', 'Order'], '--rows' => true])[1])->toBe(['No rows to create.'])
        ->and(finProtectorGenerate(['--rows' => true])[1])->toBe(['Rows web 1 created', 'Rows counter 1 created', '2 rows created.']);
});

it('ends with 2 for a name that matches nothing, as a run without --rows does', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));
    $tree->resource($tree->model('Models\\Blog\\Post'));

    Filament::getPanel('desk')->pages([AnnualSummary::class]);

    app(PermissionRegistry::class)->forget();

    foreach ([['Nope'], ['AnnualSummary'], ['Post', 'Nope']] as $names) {
        $wrong = end($names);

        foreach ([['--rows' => true], ['--rows' => true, '--dry-run' => true], []] as $options) {
            [$exit, $lines, $printed] = finProtectorGenerate(['name' => $names, ...$options]);

            expect($exit)->toBe(2)
                ->and($printed)->toContain("No model or resource is named {$wrong}.");
        }
    }

    // A short name two models share is no name either, and the models are listed as without --rows.
    [$exit, , $printed] = finProtectorGenerate(['name' => ['Post'], '--rows' => true]);
    [$plainExit, , $plain] = finProtectorGenerate(['name' => ['Post'], '--dry-run' => true]);

    expect($exit)->toBe(2)
        ->and($printed)->toContain('Post names more than one model:')
        ->and([$exit, $printed])->toBe([$plainExit, $plain])
        ->and(finProtectorRowRunStored())->toBe([]);
});

it('names a refused key with its reason, gives it no row, counts it as one to look at and exits 0', function (): void {
    $tree = HostTree::make();

    config()->set('fin-protector.custom', ['bad|key' => [], 'Export' => [], 'export' => []]);

    $tree->resource($tree->model('Models\\Post'), keys: ['view' => '123']);

    $named = fn (string $guard): array => [
        "Refused 123 no row on {$guard}: the key is made of digits only",
        "Refused Export no row on {$guard}: it differs from export only by case",
        "Refused bad|key no row on {$guard}: the key holds *, a comma or |",
        "Refused export no row on {$guard}: it differs from Export only by case",
    ];

    [$exit, $lines] = finProtectorGenerate(['--rows' => true]);

    expect($exit)->toBe(0)
        ->and($lines[0])->toBe('Rows web 5 created, 4 refused')
        ->and(array_slice($lines, 1, 4))->toEqualCanonicalizing($named('web'))
        // The counter panel has no resource: the keys with no panel are refused on its guard too.
        ->and($lines[5])->toBe('Rows counter 0 created, 3 refused')
        ->and(array_slice($lines, 6, 3))->toEqualCanonicalizing(array_values(array_diff($named('counter'), ['Refused 123 no row on counter: the key is made of digits only'])))
        ->and($lines[9])->toBe('5 rows created. 7 to look at.')
        ->and($lines)->toHaveCount(10)
        ->and(array_map(fn (string $row): string => substr($row, 0, -4), finProtectorRowRunStored()))->toBe(array_values(array_diff(finProtectorRowRunKeys('post'), ['post.view'])));

    // On every run, a dry run included.
    [$exit, $lines] = finProtectorGenerate(['--rows' => true]);

    expect($exit)->toBe(0)
        ->and($lines[0])->toBe('Rows web 0 created, 4 refused')
        ->and(end($lines))->toBe('No rows to create. 7 to look at.')
        ->and($lines)->toHaveCount(10);

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines[0])->toBe('Rows web 0 would be created, 4 refused')
        ->and(end($lines))->toBe('No rows to create. 7 to look at.')
        ->and($lines)->toHaveCount(10)
        ->and(finProtectorRowRunStored())->toHaveCount(5);
});

it('names a row stored in another spelling on every run, never as there, and exits 0', function (): void {
    finProtectorRowRunFoldsCase();

    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    Permission::create(['name' => 'Post.View', 'guard_name' => 'web']);

    $twin = 'Twin post.view stored as Post.View on web: a check for post.view finds no row';

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 5 would be created, 1 stored in another spelling', $twin, 'Dry run: no row was created.', '5 rows to create. 1 to look at.']);

    [$exit, $lines] = finProtectorGenerate(['--rows' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 5 created, 1 stored in another spelling', $twin, '5 rows created. 1 to look at.']);

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '-v' => true]);

    // It is neither created nor counted as a row that is there, and its stored row keeps its spelling.
    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Rows web 0 created, 1 stored in another spelling', $twin, 'Rows counter nothing to create', 'No rows to create. 1 to look at.'])
        ->and(DB::table('permissions')->orderBy('id')->pluck('name')->all())->toBe(['Post.View', 'post.create', 'post.delete', 'post.deleteAny', 'post.update', 'post.viewAny']);
});

it('ends with 2 and says why when the tables are missing', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    finProtectorRowRunDropsTheTables();

    [$exit, $lines, $printed] = finProtectorGenerate(['--rows' => true]);

    expect($exit)->toBe(2)
        ->and($printed)->toContain('The rows could not be created: the permission tables are missing.')
        ->and($lines)->toHaveCount(1)
        ->and(Schema::hasTable('permissions'))->toBeFalse();
});

it('ends with 2 and says why when there is no database', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    finProtectorRowRunLosesTheDatabase();

    $reason = app(PermissionRows::class)->state()[1];

    [$exit, , $printed] = finProtectorGenerate(['--rows' => true]);

    expect($reason)->toBeString()->not->toBe('')
        ->and($exit)->toBe(2)
        // The driver's message, on one line, between the sentence's first words and its full stop.
        ->and(finProtectorRowRunFlat($printed))->toContain('The rows could not be created: '.rtrim((string) $reason, '.').'.')
        ->and($printed)->not->toContain('Rows web');
});

it('ends a dry run with 0 in both states and says the rows were not looked at', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');

    finProtectorRowRunDropsTheTables();

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Rows web not looked at: the permission tables are missing',
            'Rows counter not looked at: the permission tables are missing',
        ]);

    finProtectorRowRunLosesTheDatabase();

    $reason = rtrim((string) app(PermissionRows::class)->state()[1], '.');

    [$exit, , $printed] = finProtectorGenerate(['--rows' => true, '--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorRowRunFlat((string) preg_replace('/ \.+ /', ' ', $printed)))->toBe("Rows web not looked at: {$reason} Rows counter not looked at: {$reason}");
});

it('rolls every row back, names the reason on one line and ends with 1 when an insert fails', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');

    Permission::create(['name' => 'post.view', 'guard_name' => 'web']);

    // A host's listener that fails on a row of the second guard, as a failing trigger of the host's would.
    Permission::creating(function (Permission $permission): void {
        if ($permission->guard_name === 'counter' && $permission->name === 'post.delete') {
            throw new RuntimeException("refused\n    by the host");
        }
    });

    [$exit, $lines] = finProtectorGenerate(['--rows' => true]);

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            'Rows web not created: refused by the host',
            'Rows counter not created: refused by the host',
            '0 rows created.',
        ])
        // The first guard's rows went with the second's.
        ->and(finProtectorRowRunStored())->toBe(['post.view@web']);

    // A dry run writes nothing, so it cannot fail on it.
    expect(finProtectorGenerate(['--rows' => true, '--dry-run' => true])[0])->toBe(0);
});

it('ends on the count of created rows, and on the count to create after a dry run', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'), only: ['viewAny']);

    expect(finProtectorGenerate(['--rows' => true, '--dry-run' => true])[1])->toBe(['Rows web 1 would be created', 'Dry run: no row was created.', '1 row to create.'])
        ->and(finProtectorGenerate(['--rows' => true])[1])->toBe(['Rows web 1 created', '1 row created.'])
        ->and(finProtectorGenerate(['--rows' => true])[1])->toBe(['No rows to create.']);

    $tree->resource($tree->model('Models\\Order'));
    $tree->resource($tree->model('Models\\Invoice'), panel: 'counter');

    expect(finProtectorGenerate(['--rows' => true, '--dry-run' => true])[1])->toBe(['Rows web 6 would be created', 'Rows counter 6 would be created', 'Dry run: no row was created.', '12 rows to create.'])
        ->and(finProtectorGenerate(['--rows' => true])[1])->toBe(['Rows web 6 created', 'Rows counter 6 created', '12 rows created.'])
        ->and(finProtectorGenerate(['--rows' => true, '--dry-run' => true])[1])->toBe(['No rows to create.']);
});

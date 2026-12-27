<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Roles\PermissionRows;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\AnnualSummary;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rows in the run that also writes files, fin-protector:generate without
 * --rows, on a host tree: a real run, a dry run, a named run, a run in
 * production, and a run with no tables or no database.
 *
 * A run is read through finProtectorGenerate(). A test here pins the lines
 * it is about and their order, not a run's whole output: a run prints more
 * than its rows. The one exception is a run with nothing due, whose two
 * lines are the subject.
 *
 * The fresh process a run starts after it wrote is faked by its pattern.
 * A run that must start none has every process faked.
 */

/**
 * The keys of the resources of the models named, as the config's default
 * format builds them, in the order a guard is offered them.
 *
 * @return list<string>
 */
function finProtectorFullRunKeys(string ...$models): array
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
function finProtectorFullRunStored(): array
{
    return DB::table('permissions')->orderBy('id')->get()->map(fn (object $row): string => $row->name.'@'.$row->guard_name)->all();
}

/**
 * Every permission row with all it holds, in the order the rows were made.
 *
 * @return list<array<string, mixed>>
 */
function finProtectorFullRunRows(): array
{
    return DB::table('permissions')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
}

/**
 * What a run printed as one line of text, with every gap closed to one
 * blank: a long sentence may be laid out over more than one line.
 */
function finProtectorFullRunFlat(string $printed): string
{
    return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/ \.+ /', ' ', $printed)));
}

/**
 * What the lines of a run are about, in the run's order, each kind once
 * where its lines stand together: the models, the rows, the fresh process,
 * the closing sentence, the count. A line of any other kind is passed over,
 * so a run may print more than these.
 *
 * @param  list<string>  $lines
 *
 * @return list<string>
 */
function finProtectorFullRunOrder(array $lines): array
{
    $kinds = [];

    foreach ($lines as $line) {
        $kind = match (true) {
            preg_match('/^(Created|Added|Replaced|Kept|Skipped|Missing|Would create|Would add|Would replace|Looks moved) /', $line) === 1 => 'models',
            preg_match('/^(Rows|Row|Twin|Refused)( |$)/', $line) === 1 => 'rows',
            preg_match('/^(In force|Not in force|Not callable|Does not load|Not checked|Laravel resolves|The written policies could not be checked) /', $line) === 1 => 'process',
            in_array($line, ['Nothing to generate.', 'Dry run: nothing was written.', 'Production: no file was written.'], true) => 'closing',
            preg_match('/^\d+ models?: /', $line) === 1 => 'count',
            default => null,
        };

        if ($kind !== null && end($kinds) !== $kind) {
            $kinds[] = $kind;
        }
    }

    return $kinds;
}

/**
 * The lines of a run that start with one of the words.
 *
 * @param  list<string>  $lines
 *
 * @return list<string>
 */
function finProtectorFullRunLines(array $lines, string ...$words): array
{
    return array_values(array_filter($lines, static function (string $line) use ($words): bool {
        foreach ($words as $word) {
            if (str_starts_with($line, $word.' ') || $line === $word) {
                return true;
            }
        }

        return false;
    }));
}

/**
 * The policy a run writes for the model, written by a developer: every
 * method is there, so a run has no file to write for it.
 *
 * @param  array<string, string>  $keys  ability => key
 */
function finProtectorFullRunPolicy(HostTree $tree, string $name, string $model, array $keys): string
{
    return $tree->policy('Policies\\'.$name, app(PolicyText::class)->newFile($tree->root.'Policies\\'.$name, $model, BaseUser::class, $keys));
}

/**
 * The ground of a case twin: a name column that takes two spellings that
 * differ by case for one name. On SQLite a column of its own stands in for
 * a server's collation, as in WriterTest.php. Where the run's database
 * tells the two apart, the test is skipped and says so.
 */
function finProtectorFullRunFoldsCase(): void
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
function finProtectorFullRunDropsTheTables(): void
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
 * driver's message holds one too. Returns the reason a run gives, without
 * its full stop.
 */
function finProtectorFullRunLosesTheDatabase(): string
{
    config()->set('database.connections.gone', ['driver' => 'sqlite', 'database' => "/nonexistent/fin-protector\n    rows.sqlite", 'prefix' => '']);

    $elsewhere = new class extends Permission
    {
        protected $connection = 'gone';
    };

    app(PermissionRegistrar::class)->setPermissionClass($elsewhere::class);

    return rtrim((string) app(PermissionRows::class)->state()[1], '.');
}

it('gives every offered key a row after a run: resources, pages, widgets and custom keys', function (): void {
    $tree = HostTree::make();

    config()->set('fin-protector.custom', ['reports.export' => []]);

    // The app's own default guard is one no panel is on.
    config()->set('auth.guards.api', ['driver' => 'session', 'provider' => 'users']);
    config()->set('auth.defaults.guard', 'api');

    $tree->resource($tree->model('Models\\Post'));
    $tree->resource($tree->model('Models\\Invoice'), panel: 'counter');

    Filament::getPanel('desk')->pages([AnnualSummary::class])->widgets([RevenueChart::class]);

    app(PermissionRegistry::class)->forget();

    $page = array_values(finProtectorEntry(AnnualSummary::class, 'desk')?->keys ?? []);
    $widget = array_values(finProtectorEntry(RevenueChart::class, 'desk')?->keys ?? []);

    finProtectorNewProcess($tree);
    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    expect(finProtectorFullRunStored())->toBe([]);

    [$exit, $lines] = finProtectorGenerate();

    $offered = static function (string $guard): array {
        $keys = app(PermissionTree::class)->offered($guard);

        sort($keys, SORT_STRING);

        return $keys;
    };

    $stored = static function (string $guard): array {
        $names = DB::table('permissions')->where('guard_name', $guard)->pluck('name')->all();

        sort($names, SORT_STRING);

        return $names;
    };

    expect($exit)->toBe(0)
        ->and($page)->toHaveCount(1)
        ->and($widget)->toHaveCount(1)
        // A resource's keys, the page's, the widget's and the custom key on the first guard; a resource's keys and the custom key, which has no panel, on the second.
        ->and($offered('web'))->toHaveCount(9)->toContain($page[0], $widget[0], 'reports.export', ...finProtectorFullRunKeys('post'))
        ->and($offered('counter'))->toHaveCount(7)->toContain('reports.export', ...finProtectorFullRunKeys('invoice'))
        // Every key the editor offers on a guard has its row there, and there is no other row.
        ->and($stored('web'))->toBe($offered('web'))
        ->and($stored('counter'))->toBe($offered('counter'))
        ->and(DB::table('permissions')->whereNotIn('guard_name', ['web', 'counter'])->count())->toBe(0)
        ->and($lines)->toContain('Rows web 9 created', 'Rows counter 7 created');
});

it('prints the row lines after the models\' lines and before the count', function (): void {
    $tree = HostTree::make();

    config()->set('fin-protector.custom', ['bad|key' => []]);

    $tree->resource($tree->model('Models\\Post'));
    $tree->resource($tree->model('Models\\Order'), panel: 'counter');

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorFullRunOrder($lines))->toBe(['models', 'rows', 'closing', 'count'])
        ->and($lines[count($lines) - 2])->toStartWith('2 models: ')
        ->and(end($lines))->toBe('A run would leave open: 0 errors, 1 warning.');

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    // The fresh process speaks after the rows: the run does its work in this order.
    expect($exit)->toBe(0)
        ->and(finProtectorFullRunOrder($lines))->toBe(['models', 'rows', 'process', 'count'])
        // Guard by guard in the panels' order: the guard's line, its keys, then what is refused.
        ->and(finProtectorFullRunLines($lines, 'Rows', 'Refused'))->toBe([
            'Rows web 6 created, 1 refused',
            'Refused bad|key no row on web: the key holds *, a comma or |',
            'Rows counter 6 created, 1 refused',
            'Refused bad|key no row on counter: the key holds *, a comma or |',
        ])
        ->and(array_search('Row post.viewAny created on web', $lines, true))->toBeGreaterThan(array_search('Rows web 6 created, 1 refused', $lines, true))
        ->and(array_search('Row post.viewAny created on web', $lines, true))->toBeLessThan(array_search('Refused bad|key no row on web: the key holds *, a comma or |', $lines, true))
        ->and($lines)->toContain('Row order.viewAny created on counter')
        ->and($lines[count($lines) - 2])->toBe('2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 2 to look at.')
        ->and(end($lines))->toBe('Still open: 0 errors, 1 warning. Run php artisan fin-protector:check.');

    // In production the closing sentence stands where the fresh process's lines stand in a run that writes files.
    $tree->resource($tree->model('Models\\Invoice'));

    finProtectorNewProcess($tree);

    $this->app['env'] = 'production';

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and(finProtectorFullRunOrder($lines))->toBe(['models', 'rows', 'closing', 'count'])
        ->and(finProtectorFullRunLines($lines, 'Missing', 'Rows'))->toBe([
            'Missing app/Policies/InvoicePolicy.php not created in production: 6 methods',
            'Rows web 6 created, 1 refused',
            'Rows counter 0 created, 1 refused',
        ])
        ->and(end($lines))->toBe('Still open: 1 error, 1 warning. Run php artisan fin-protector:check.');
});

it('writes no row in a dry run and says what it would create', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post));

    Permission::create(['name' => 'post.view', 'guard_name' => 'web']);

    Process::fake(['*' => static fn () => Process::result('')]);

    $stored = finProtectorFullRunRows();
    $before = $tree->hash();
    $sent = [];

    DB::listen(function (QueryExecuted $query) use (&$sent): void {
        $sent[] = strtolower((string) strtok(ltrim($query->sql), ' '));
    });

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Would create app/Policies/PostPolicy.php 6 methods', 'Rows web 5 would be created', 'Dry run: nothing was written.')
        ->and($lines)->not->toContain('Nothing to generate.')
        // No key is named to a run that does not ask for more.
        ->and(finProtectorFullRunLines($lines, 'Row'))->toBe([])
        // It read, and it wrote nothing: no row and no file.
        ->and($sent)->not->toBe([])
        ->and(array_values(array_unique($sent)))->toBe(['select'])
        ->and(finProtectorFullRunRows())->toBe($stored)
        ->and($stored)->toHaveCount(1)
        ->and($tree->hash())->toBe($before);

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    // A run that asks for more names each key, in the conditional.
    expect($exit)->toBe(0)
        ->and(finProtectorFullRunLines($lines, 'Row'))->toBe([
            'Row post.create would be created on web',
            'Row post.delete would be created on web',
            'Row post.deleteAny would be created on web',
            'Row post.update would be created on web',
            'Row post.viewAny would be created on web',
        ])
        ->and(finProtectorFullRunRows())->toBe($stored)
        ->and($tree->hash())->toBe($before);

    // No file is due and only rows are: the model's policy is complete.
    finProtectorFullRunPolicy($tree, 'PostPolicy', $post, $keys);

    finProtectorNewProcess($tree);

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Rows web 5 would be created', 'Dry run: nothing was written.')
        ->and($lines)->not->toContain('Nothing to generate.')
        ->and(end($lines))->toBe('1 model: 0 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped.')
        ->and(finProtectorFullRunRows())->toBe($stored)
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('names in a dry run every write the real run then makes, and no other', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $invoice = $tree->model('Models\\Invoice');

    config()->set('fin-protector.custom', ['reports.export' => []]);

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');

    $orderKeys = finProtectorKeysOf($tree, $tree->resource($order));
    $invoiceKeys = finProtectorKeysOf($tree, $tree->resource($invoice, panel: 'counter'), 'counter');

    // One model has no policy, one policy lacks two methods, one is complete.
    $tree->policy('Policies\\OrderPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\OrderPolicy',
        finProtectorMethods(array_diff_key($orderKeys, ['delete' => true, 'deleteAny' => true])),
        [$order, User::class],
    ));

    finProtectorFullRunPolicy($tree, 'InvoicePolicy', $invoice, $invoiceKeys);

    // Two rows are there already, one on each guard.
    Permission::create(['name' => 'post.view', 'guard_name' => 'web']);
    Permission::create(['name' => 'invoice.update', 'guard_name' => 'counter']);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $files = static function () use ($tree): array {
        $hashes = [];

        foreach (['PostPolicy', 'OrderPolicy', 'InvoicePolicy'] as $name) {
            $file = $tree->path("app/Policies/{$name}.php");

            $hashes["app/Policies/{$name}.php"] = is_file($file) ? hash_file('sha256', $file) : null;
        }

        return $hashes;
    };

    $rowsBefore = finProtectorFullRunStored();
    $filesBefore = $files();
    $treeBefore = $tree->hash();

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorFullRunStored())->toBe($rowsBefore)
        ->and($tree->hash())->toBe($treeBefore);

    // What a new process starts with, as the real run a developer types next has.
    $tree->renewLoader();
    app(PermissionRegistry::class)->forget();

    [$exit, $real] = finProtectorGenerate(['-v' => true]);

    // The dry run's lines about a write, in the real run's words.
    $named = array_map(
        static fn (string $line): string => str_replace(['Would create ', 'Would add ', ' would be created'], ['Created ', 'Added ', ' created'], $line),
        finProtectorFullRunLines($dry, 'Would create', 'Would add', 'Would replace', 'Rows', 'Row'),
    );
    $made = finProtectorFullRunLines($real, 'Created', 'Added', 'Replaced', 'Rows', 'Row');

    sort($named, SORT_STRING);
    sort($made, SORT_STRING);

    // What the real run wrote, read from the disk and from the database and worded as its lines word it.
    $changed = array_keys(array_filter($files(), static fn (?string $hash, string $file): bool => $hash !== $filesBefore[$file], ARRAY_FILTER_USE_BOTH));
    $created = array_map(
        static fn (string $row): string => 'Row '.substr($row, 0, (int) strrpos($row, '@')).' created on '.substr($row, (int) strrpos($row, '@') + 1),
        array_values(array_diff(finProtectorFullRunStored(), $rowsBefore)),
    );

    sort($created, SORT_STRING);

    expect($exit)->toBe(0)
        ->and($named)->toBe($made)
        ->and($made)->toContain(
            'Created app/Policies/PostPolicy.php 6 methods',
            'Added app/Policies/OrderPolicy.php delete, deleteAny',
            'Rows web 12 created',
            'Rows counter 12 created',
            'Row reports.export created on counter',
        )
        // No other write: the files the lines name are the files that changed, and the rows they name are the rows that are new.
        ->and($changed)->toBe(['app/Policies/PostPolicy.php', 'app/Policies/OrderPolicy.php'])
        ->and(finProtectorFullRunLines($made, 'Row'))->toBe($created)
        ->and($created)->toHaveCount(24)
        ->and(array_slice(finProtectorFullRunStored(), 0, 2))->toBe($rowsBefore);
});

it('makes only the named models\' rows in a named run, and writes only their files', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    config()->set('fin-protector.custom', ['reports.export' => []]);

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');
    $tree->resource($order);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['name' => ['Post'], '--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Would create app/Policies/PostPolicy.php 6 methods', 'Rows web 6 would be created', 'Rows counter 6 would be created')
        ->and(finProtectorFullRunStored())->toBe([]);

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate(['name' => ['Post']]);

    $stored = finProtectorFullRunStored();
    $expected = [
        ...array_map(fn (string $key): string => $key.'@web', finProtectorFullRunKeys('post')),
        ...array_map(fn (string $key): string => $key.'@counter', finProtectorFullRunKeys('post')),
    ];

    sort($stored, SORT_STRING);
    sort($expected, SORT_STRING);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Created app/Policies/PostPolicy.php 6 methods', 'Rows web 6 created', 'Rows counter 6 created')
        // The named model's rows on both of its guards, and no row of the other model or of the key that belongs to no model.
        ->and($stored)->toBe($expected)
        ->and(is_file($tree->path('app/Policies/PostPolicy.php')))->toBeTrue()
        ->and(is_file($tree->path('app/Policies/OrderPolicy.php')))->toBeFalse();

    finProtectorNewProcess($tree);

    // A run with no name makes the rest: the other model's file and rows, and the custom key's row on each guard.
    [$exit, $lines] = finProtectorGenerate();

    $custom = DB::table('permissions')->where('name', 'reports.export')->pluck('guard_name')->all();

    sort($custom, SORT_STRING);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Created app/Policies/OrderPolicy.php 6 methods', 'Rows web 7 created', 'Rows counter 1 created')
        ->and($custom)->toBe(['counter', 'web'])
        ->and(DB::table('permissions')->count())->toBe(20);
});

it('creates the rows in production and writes no file there', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $postKeys = finProtectorKeysOf($tree, $tree->resource($post));
    $orderKeys = finProtectorKeysOf($tree, $tree->resource($order));

    finProtectorFullRunPolicy($tree, 'PostPolicy', $post, $postKeys);

    Process::fake(['*' => static fn () => Process::result('')]);

    $before = $tree->hash();

    $this->app['env'] = 'production';

    [$exit, $lines, $printed] = finProtectorGenerate();

    $stored = array_map(fn (string $row): string => substr($row, 0, -4), finProtectorFullRunStored());

    sort($stored, SORT_STRING);

    // A file is missing, so the run ends with 1. The rows are made all the same, the missing policy's among them.
    expect($exit)->toBe(1)
        ->and($lines)->toContain('Missing app/Policies/OrderPolicy.php not created in production: 6 methods', 'Rows web 12 created', 'Production: no file was written.')
        ->and($lines)->not->toContain('Nothing to generate.')
        ->and($printed)->not->toContain('nothing was written')
        ->and(finProtectorFullRunOrder($lines))->toBe(['models', 'rows', 'closing', 'count'])
        ->and($tree->hash())->toBe($before)
        ->and($stored)->toBe(finProtectorFullRunKeys('order', 'post'));

    // The missing policy is deployed, and a third model comes with its policy: every file is in place and rows are due.
    $invoice = $tree->model('Models\\Invoice');
    $invoiceKeys = finProtectorKeysOf($tree, $tree->resource($invoice));

    finProtectorFullRunPolicy($tree, 'OrderPolicy', $order, $orderKeys);
    finProtectorFullRunPolicy($tree, 'InvoicePolicy', $invoice, $invoiceKeys);

    finProtectorNewProcess($tree);

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate();

    // No file is missing: no sentence about production, and the run ends with 0.
    expect($exit)->toBe(0)
        ->and($lines)->toContain('Rows web 6 created')
        ->and(array_values(array_filter($lines, static fn (string $line): bool => str_starts_with($line, 'Production:') || $line === 'Nothing to generate.')))->toBe([])
        ->and(end($lines))->toBe('3 models: 0 missing, 3 kept, 0 skipped.')
        ->and($tree->hash())->toBe($before)
        ->and(DB::table('permissions')->where('guard_name', 'web')->count())->toBe(18);

    finProtectorNewProcess($tree);

    // Nothing is due any more, and the run says so as it does anywhere.
    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Nothing to generate.', '3 models: 0 missing, 3 kept, 0 skipped.'])
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('writes its files, skips the rows with the reason and ends with 1 when the tables are missing', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');

    finProtectorFullRunDropsTheTables();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toContain(
            'Created app/Policies/PostPolicy.php 6 methods',
            'Rows web skipped: the permission tables are missing',
            'Rows counter skipped: the permission tables are missing',
            // The file was written, so the fresh process is asked about it.
            'Laravel resolves the written policy for 1 of 1 models.',
        )
        ->and($lines)->not->toContain('Nothing to generate.')
        ->and(finProtectorFullRunOrder($lines))->toBe(['models', 'rows', 'process', 'count'])
        // A guard that was not looked at names no key, so it adds nothing to look at.
        ->and(end($lines))->toBe('1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped.')
        ->and(finProtectorLint((string) file_get_contents($tree->path('app/Policies/PostPolicy.php'))))->toBe('ok')
        ->and(Schema::hasTable('permissions'))->toBeFalse();

    finProtectorNewProcess($tree);

    // The file is in place now and the rows still cannot be made: the run says so again, does not say that nothing is to generate, and ends with 1.
    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and(finProtectorFullRunLines($lines, 'Rows'))->toBe([
            'Rows web skipped: the permission tables are missing',
            'Rows counter skipped: the permission tables are missing',
        ])
        ->and($lines)->not->toContain('Nothing to generate.')
        ->and(end($lines))->toBe('1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.');

    finProtectorNewProcess($tree);

    // In production too: no file is missing there, and the rows are.
    $this->app['env'] = 'production';

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toContain('Rows web skipped: the permission tables are missing', 'Rows counter skipped: the permission tables are missing')
        ->and(array_values(array_filter($lines, static fn (string $line): bool => str_starts_with($line, 'Production:') || $line === 'Nothing to generate.')))->toBe([]);

    // Only the run that wrote a file asked a fresh process.
    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('writes its files, skips the rows with the reason and ends with 1 when there is no database', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');

    $reason = finProtectorFullRunLosesTheDatabase();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines, $printed] = finProtectorGenerate();

    expect($reason)->not->toBe('')
        ->and($exit)->toBe(1)
        ->and($lines)->toContain('Created app/Policies/PostPolicy.php 6 methods', 'Laravel resolves the written policy for 1 of 1 models.')
        // The driver's message, on one line, on each guard's line.
        ->and(finProtectorFullRunFlat($printed))->toContain("Rows web skipped: {$reason} Rows counter skipped: {$reason}")
        ->and($lines)->not->toContain('Nothing to generate.')
        ->and(is_file($tree->path('app/Policies/PostPolicy.php')))->toBeTrue();

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('ends a dry run with 0 in both states and says the rows were not looked at', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post));

    Process::fake(['*' => static fn () => Process::result('')]);

    finProtectorFullRunDropsTheTables();

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toContain(
            'Would create app/Policies/PostPolicy.php 6 methods',
            'Rows web not looked at: the permission tables are missing',
            'Rows counter not looked at: the permission tables are missing',
            'Dry run: nothing was written.',
        )
        ->and(finProtectorFullRunOrder($lines))->toBe(['models', 'rows', 'closing', 'count'])
        ->and($tree->hash())->toBe($before);

    // No file is due and the rows could not be looked at: the run says neither that it would write nor that nothing is to generate.
    finProtectorFullRunPolicy($tree, 'PostPolicy', $post, $keys);

    finProtectorNewProcess($tree);

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorFullRunLines($lines, 'Rows'))->toBe([
            'Rows web not looked at: the permission tables are missing',
            'Rows counter not looked at: the permission tables are missing',
        ])
        ->and(array_values(array_intersect($lines, ['Nothing to generate.', 'Dry run: nothing was written.'])))->toBe([])
        ->and(end($lines))->toBe('1 model: 0 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped.')
        ->and($tree->hash())->toBe($before);

    $reason = finProtectorFullRunLosesTheDatabase();

    finProtectorNewProcess($tree);

    [$exit, , $printed] = finProtectorGenerate(['--dry-run' => true]);

    expect($reason)->not->toBe('')
        ->and($exit)->toBe(0)
        ->and(finProtectorFullRunFlat($printed))->toContain("Rows web not looked at: {$reason} Rows counter not looked at: {$reason}")
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('counts a refused key and a row stored in another spelling as one to look at each, and ends with 0', function (): void {
    finProtectorFullRunFoldsCase();

    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    config()->set('fin-protector.custom', ['bad|key' => []]);

    $postKeys = finProtectorKeysOf($tree, $tree->resource($post));
    $orderKeys = finProtectorKeysOf($tree, $tree->resource($order));

    // Both policies are complete. One has a method that does not name its key, so its model is one to look at.
    finProtectorFullRunPolicy($tree, 'PostPolicy', $post, $postKeys);

    $tree->policy('Policies\\OrderPolicy', finProtectorPolicyCode($tree->root.'Policies\\OrderPolicy', finProtectorMethods([...$orderKeys, 'view' => 'order.read']), [User::class]));

    Permission::create(['name' => 'Post.View', 'guard_name' => 'web']);

    Process::fake(['*' => static fn () => Process::result('')]);

    $named = [
        'Twin post.view stored as Post.View on web: a check for post.view finds no row',
        'Refused bad|key no row on web: the key holds *, a comma or |',
        'Refused bad|key no row on counter: the key holds *, a comma or |',
    ];

    [$exit, $lines] = finProtectorGenerate();

    // One model, one row in another spelling, and the refused key on each of the two guards: four to look at.
    expect($exit)->toBe(0)
        ->and($lines)->toContain(
            'Kept app/Policies/OrderPolicy.php view does not name order.view',
            'Rows web 11 created, 1 stored in another spelling, 1 refused',
            'Rows counter 0 created, 1 refused',
            ...$named,
        )
        ->and($lines)->not->toContain('Nothing to generate.')
        ->and($lines[count($lines) - 2])->toBe('2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped. 4 to look at.')
        ->and(end($lines))->toBe('Still open: 0 errors, 3 warnings. Run php artisan fin-protector:check.')
        // Neither got a row: the stored spelling stands as it was.
        ->and(DB::table('permissions')->whereIn('name', ['post.view', 'bad|key'])->pluck('name')->all())->toBe(['Post.View'])
        ->and(DB::table('permissions')->count())->toBe(12);

    // On every run, also where nothing is due: named again, counted again, and the exit code stays 0.
    foreach ([[[], '2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped. 4 to look at.', 'Rows web 0 created, 1 stored in another spelling, 1 refused'], [['--dry-run' => true], '2 models: 0 to create, 0 to add to, 0 to replace in, 2 kept, 0 skipped. 4 to look at.', 'Rows web 0 would be created, 1 stored in another spelling, 1 refused']] as [$parameters, $count, $guard]) {
        finProtectorNewProcess($tree);

        [$exit, $lines] = finProtectorGenerate($parameters);

        expect($exit)->toBe(0)
            ->and($lines)->toContain('Nothing to generate.', $guard, ...$named)
            ->and($lines[count($lines) - 2])->toBe($count)
            ->and(end($lines))->toBe($parameters === [] ? 'Still open: 0 errors, 3 warnings. Run php artisan fin-protector:check.' : 'A run would leave open: 0 errors, 3 warnings.');
    }

    finProtectorNewProcess($tree);

    $this->app['env'] = 'production';

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Nothing to generate.', ...$named)
        ->and($lines[count($lines) - 2])->toBe('2 models: 0 missing, 2 kept, 0 skipped. 4 to look at.')
        ->and(end($lines))->toBe('Still open: 0 errors, 3 warnings. Run php artisan fin-protector:check.')
        ->and(DB::table('permissions')->count())->toBe(12);

    Process::assertNothingRan();
});

it('ends with 1 and keeps the written files when an insert fails', function (): void {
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

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toContain(
            'Created app/Policies/PostPolicy.php 6 methods',
            'Rows web not created: refused by the host',
            'Rows counter not created: refused by the host',
            // The file was written before the rows were tried, and the fresh process is asked about it.
            'Laravel resolves the written policy for 1 of 1 models.',
        )
        ->and($lines)->not->toContain('Nothing to generate.')
        ->and(finProtectorFullRunOrder($lines))->toBe(['models', 'rows', 'process', 'count'])
        ->and(finProtectorLint((string) file_get_contents($tree->path('app/Policies/PostPolicy.php'))))->toBe('ok')
        // The first guard's rows went with the second's.
        ->and(finProtectorFullRunStored())->toBe(['post.view@web']);

    $written = $tree->hash();

    finProtectorNewProcess($tree);

    // The next run has no file to write and the same rows to make. It fails on them again and does not say that nothing is to generate.
    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toContain('Rows web not created: refused by the host', 'Rows counter not created: refused by the host')
        ->and($lines)->not->toContain('Nothing to generate.')
        ->and($tree->hash())->toBe($written)
        ->and(finProtectorFullRunStored())->toBe(['post.view@web']);

    finProtectorNewProcess($tree);

    // A dry run writes nothing, so it cannot fail on it.
    expect(finProtectorGenerate(['--dry-run' => true])[0])->toBe(0);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('says Nothing to generate. only when no file and no row is due', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post));

    Process::fake(['*' => static fn () => Process::result('')]);

    finProtectorRowsInPlace();

    // The helper made the row of every key the guard is offered, and no other.
    expect(finProtectorFullRunStored())->toBe(array_map(fn (string $key): string => $key.'@web', finProtectorFullRunKeys('post')));

    // A file is due and no row is.
    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Would create app/Policies/PostPolicy.php 6 methods', 'Dry run: nothing was written.')
        ->and($lines)->not->toContain('Nothing to generate.')
        ->and(finProtectorFullRunLines($lines, 'Rows', 'Row'))->toBe([]);

    // No file is due and a row is: the policy is complete, and a key has come that has no row yet.
    finProtectorFullRunPolicy($tree, 'PostPolicy', $post, $keys);

    config()->set('fin-protector.custom', ['reports.export' => []]);

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Rows web 1 would be created', 'Rows counter 1 would be created', 'Dry run: nothing was written.')
        ->and($lines)->not->toContain('Nothing to generate.');

    // Neither is due.
    finProtectorRowsInPlace();

    $stored = finProtectorFullRunRows();
    $before = $tree->hash();

    foreach ([
        [['--dry-run' => true], '1 model: 0 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped.'],
        [[], '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.'],
    ] as [$parameters, $count]) {
        finProtectorNewProcess($tree);

        [$exit, $lines] = finProtectorGenerate($parameters);

        expect($exit)->toBe(0)
            ->and($lines)->toBe(['Nothing to generate.', $count]);
    }

    finProtectorNewProcess($tree);

    $this->app['env'] = 'production';

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Nothing to generate.', '1 model: 0 missing, 1 kept, 0 skipped.'])
        ->and(finProtectorFullRunRows())->toBe($stored)
        ->and($stored)->toHaveCount(8)
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('creates nothing and deletes nothing on a second run', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');
    $tree->resource($tree->model('Models\\Order'));

    // A key's own row, a row no key matches, and a row of a key's name on a guard no panel is on, each written long ago.
    foreach ([['post.view', 'web'], ['legacy.export', 'web'], ['post.update', 'api']] as [$name, $guard]) {
        DB::table('permissions')->insert(['name' => $name, 'guard_name' => $guard, 'created_at' => '2020-01-02 03:04:05', 'updated_at' => '2020-01-02 03:04:05']);
    }

    $found = finProtectorFullRunRows();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    $made = finProtectorFullRunRows();

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Rows web 11 created', 'Rows counter 6 created')
        ->and($found)->toHaveCount(3)
        // The rows before the run are the first rows after it, each as it was.
        ->and(array_slice($made, 0, 3))->toBe($found)
        ->and($made)->toHaveCount(20);

    $written = $tree->hash();

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    // The second run: no row is made, none is changed, none is gone, and no file is touched.
    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Nothing to generate.', '1 row that nothing declares: php artisan fin-protector:check -v lists them.', '2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped.'])
        ->and(finProtectorFullRunRows())->toBe($made)
        ->and($tree->hash())->toBe($written);

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    // A run that asks for more says of each guard that it has nothing to create.
    expect($exit)->toBe(0)
        ->and(finProtectorFullRunLines($lines, 'Rows', 'Row'))->toBe(['Rows web nothing to create', 'Rows counter nothing to create'])
        ->and(finProtectorFullRunOrder($lines))->toBe(['models', 'rows', 'closing', 'count'])
        ->and(finProtectorFullRunRows())->toBe($made)
        ->and($tree->hash())->toBe($written);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('starts the fresh process for written files only, never for rows', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post));

    finProtectorFullRunPolicy($tree, 'PostPolicy', $post, $keys);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    // Rows were made and no file was written: no process is asked, and nothing is said of one.
    expect($exit)->toBe(0)
        ->and($lines)->toContain('Rows web 6 created')
        ->and(finProtectorFullRunOrder($lines))->toBe(['rows', 'count'])
        ->and(DB::table('permissions')->count())->toBe(6);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);

    // A file is written and no row is made: the process is asked once.
    $tree->resource($tree->model('Models\\Order'));

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Created app/Policies/OrderPolicy.php 6 methods', 'Laravel resolves the written policy for 1 of 1 models.')
        ->and(finProtectorFullRunOrder($lines))->toBe(['models', 'process', 'count'])
        ->and(DB::table('permissions')->count())->toBe(12);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);

    // A file is written and rows are made: once again, for the file.
    $tree->resource($tree->model('Models\\Invoice'));

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Created app/Policies/InvoicePolicy.php 6 methods', 'Rows web 6 created', 'Laravel resolves the written policy for 1 of 1 models.')
        ->and(finProtectorFullRunOrder($lines))->toBe(['models', 'rows', 'process', 'count']);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 2);
});

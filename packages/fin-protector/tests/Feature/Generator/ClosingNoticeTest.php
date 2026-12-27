<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Roles\PermissionRows;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * What fin-protector:generate says when it closes resources: how many were
 * open to every panel user and get their first policy in force, and how
 * many roles hold at least one of their permissions.
 *
 * Every test builds a host's project in a tree of its own and runs the
 * command as a developer types it. The fresh process a run starts is faked
 * by its pattern, with the lines the hidden command would print for the
 * state the tree is in when the process starts; the lint the writer runs
 * over a changed file stays a real process. A test pins the notice's own
 * lines and their place, not a run's whole output.
 */

/**
 * The lines of a run that are the notice's: what the run closes, what it
 * could not count, and the sentences about the roles.
 *
 * @param  list<string>  $lines
 *
 * @return list<string>
 */
function finProtectorNoticeOf(array $lines): array
{
    return array_values(array_filter($lines, static fn (string $line): bool => preg_match(
        '/^(This run closes |A run would close |What this run closes |What a run would close |\d+ of \d+ roles? holds? |No role holds |The roles were not counted|Roles that hold none)/',
        $line,
    ) === 1));
}

/**
 * The first sentence, as a real run says it and as a dry run does.
 */
function finProtectorNoticeCloses(int $resources, bool $dry = false): string
{
    if ($dry) {
        return $resources === 1
            ? 'A run would close 1 resource that is open to every panel user.'
            : "A run would close {$resources} resources that are open to every panel user.";
    }

    return $resources === 1
        ? 'This run closes 1 resource that was open to every panel user.'
        : "This run closes {$resources} resources that were open to every panel user.";
}

/**
 * A tree with two models of the app and no policy, each with a resource on
 * the desk panel that declares viewAny and view.
 *
 * @return array{0: HostTree, 1: class-string, 2: class-string, 3: array<string, string>, 4: array<string, string>} the tree, the two models, and each resource's keys by ability
 */
function finProtectorNoticeHost(): array
{
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $postKeys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));
    $orderKeys = finProtectorKeysOf($tree, $tree->resource($order, only: ['viewAny', 'view']));

    return [$tree, $post, $order, $postKeys, $orderKeys];
}

/**
 * The row of a key on a guard, made where it is not there. A row is the
 * key's own only where its stored name is the key letter for letter.
 */
function finProtectorNoticeRow(string $key, string $guard = 'web'): Permission
{
    foreach (Permission::query()->where('guard_name', $guard)->get() as $row) {
        if ($row->name === $key) {
            return $row;
        }
    }

    return Permission::create(['name' => $key, 'guard_name' => $guard]);
}

/**
 * Roles on one guard, each holding the rows of the keys given.
 *
 * @param  array<string, list<string>>  $holds  role name => the keys whose rows it holds
 */
function finProtectorNoticeRoles(array $holds, string $guard = 'web'): void
{
    foreach ($holds as $name => $keys) {
        $role = Role::create(['name' => $name, 'guard_name' => $guard]);

        foreach ($keys as $key) {
            $role->givePermissionTo(finProtectorNoticeRow($key, $guard));
        }
    }
}

/**
 * The policy an earlier run wrote for a model, put at its place by hand:
 * the generator's own text for the keys given. Returns the file's path.
 *
 * @param  array<string, string>  $keys  ability => key
 */
function finProtectorNoticePolicyOnDisk(HostTree $tree, string $model, string $class, array $keys): string
{
    return $tree->policy($class, app(PolicyText::class)->newFile($class, $model, BaseUser::class, $keys));
}

/**
 * A provider of the generator's name as a host keeps it: the lines given as
 * the body of boot().
 */
function finProtectorNoticeProvider(HostTree $tree, string $boot): string
{
    return "<?php\n\nnamespace {$tree->root}Providers;\n\nuse Illuminate\\Support\\Facades\\Gate;\nuse Illuminate\\Support\\ServiceProvider;\n\n"
        ."class ProtectorPolicyServiceProvider extends ServiceProvider\n{\n    public function boot(): void\n    {\n{$boot}    }\n}\n";
}

/**
 * One call as the generator writes it into boot().
 */
function finProtectorNoticeCall(string $model, string $policy): string
{
    return "        Gate::policy(\n            \\{$model}::class,\n            \\{$policy}::class,\n        );\n";
}

/**
 * The tree's provider list with the generator's provider added to it.
 */
function finProtectorNoticeListed(HostTree $tree): string
{
    return "<?php\n\nuse {$tree->root}Providers\\AppServiceProvider;\nuse {$tree->root}Providers\\ProtectorPolicyServiceProvider;\n\nreturn [\n    AppServiceProvider::class,\n    ProtectorPolicyServiceProvider::class,\n];\n";
}

/**
 * A policy as an earlier generator left it in app/Policies for a package's
 * model: the trait given, the acting user typed as the base user class
 * under an alias, the record typed by an import, one method per key.
 * Returns the class.
 *
 * @param  array<string, string>  $keys  method name => key
 */
function finProtectorNoticeOldPolicy(HostTree $tree, string $model, array $keys, string $trait = HandlesAuthorization::class): string
{
    $class = $tree->root.'Policies\\'.class_basename($model).'Policy';
    $record = class_basename($model);
    $methods = [];

    foreach ($keys as $name => $key) {
        $taken = $name === 'viewAny' ? '' : ", {$record} \$record";

        $methods[] = "    public function {$name}(AuthUser \$authUser{$taken}): bool\n    {\n        return \$authUser->can(".var_export($key, true).");\n    }";
    }

    $tree->policy($class, "<?php\n\nnamespace {$tree->root}Policies;\n\nuse {$model};\nuse {$trait};\nuse ".BaseUser::class." as AuthUser;\n\n"
        ."class {$record}Policy\n{\n    use ".class_basename($trait).";\n\n".implode("\n\n", $methods)."\n}\n");

    return $class;
}

/**
 * Runs $run while a loader is registered that answers from its class map
 * alone, as an optimized, authoritative autoload dump registers one. Its
 * map holds the classes given, each with its file.
 *
 * @param  array<string, string>  $held  class => file
 * @param  Closure(): mixed  $run
 */
function finProtectorNoticeUnderClassMap(HostTree $tree, array $held, Closure $run): mixed
{
    $loader = new ClassLoader($tree->path('authoritative/vendor'));
    $loader->setClassMapAuthoritative(true);
    $loader->addClassMap($held);
    $loader->register();

    try {
        return $run();
    } finally {
        $loader->unregister();
    }
}

/**
 * What a fresh process prints for the tree as it stands when the process
 * starts, as the research saw a process answer in each state. It reads the
 * files on disk and nothing of the run's plan.
 *
 * A model of the app has its policy in force where the class Laravel finds
 * by name has its file. A package's model has the class in force that the
 * generator's provider names for it, where the provider's file is there and
 * the application loads it: the list names it, or the tree says the
 * application has it loaded all the same. A cached config that does not
 * list the provider hides it. A class an authoritative class map lacks is
 * not found by PHP: its policy is not in force, and a provider of such a
 * class registers nothing.
 *
 * @param  array<string, string>  $byName  model => the policy class Laravel finds by name
 * @param  list<string>  $byCall  the models only a call in the provider brings a policy for
 * @param  array{hidden?: bool, loaded?: bool, lacks?: list<string>}  $state
 *
 * @return Closure(): string
 */
function finProtectorNoticeFresh(HostTree $tree, array $byName, array $byCall = [], array $state = []): Closure
{
    return static function () use ($tree, $byName, $byCall, $state): string {
        $file = static fn (string $class): string => $tree->path('app/'.str_replace('\\', '/', substr(ltrim($class, '\\'), strlen($tree->root))).'.php');
        $lacks = array_map('strtolower', $state['lacks'] ?? []);
        $found = static fn (string $class): bool => is_file($file($class)) && ! in_array(strtolower(ltrim($class, '\\')), $lacks, true);

        $lines = '';

        foreach ($byName as $model => $class) {
            $lines .= $found($class) ? finProtectorStateFor($model, $class, $file($class)) : finProtectorStateFor($model);
        }

        $list = $tree->path('bootstrap/providers.php');
        $listed = is_file($list) && str_contains((string) file_get_contents($list), 'ProtectorPolicyServiceProvider');
        $booted = $found($tree->providerClass()) && (($state['loaded'] ?? false) || ($listed && ! ($state['hidden'] ?? false)));
        $calls = $booted ? (string) file_get_contents($file($tree->providerClass())) : '';

        foreach ($byCall as $model) {
            $named = preg_match('/Gate::policy\(\s*\\\\'.preg_quote($model, '/').'::class,\s*\\\\([\w\\\\]+)::class/', $calls, $call) === 1 ? $call[1] : null;

            $lines .= $named !== null && $found($named) ? finProtectorStateFor($model, $named, $file($named)) : finProtectorStateFor($model);
        }

        return $lines.finProtectorStateDone();
    };
}

/**
 * A Gate of a class of the host's own that hands every call on to
 * Laravel's: it answers as Laravel's does, and the host's policy guess
 * cannot be read from it.
 */
function finProtectorNoticeForeignGate(): void
{
    $gate = Gate::getFacadeRoot();

    Gate::swap(new class($gate)
    {
        public function __construct(private readonly object $gate) {}

        /**
         * @param  array<int, mixed>  $arguments
         */
        public function __call(string $method, array $arguments): mixed
        {
            return $this->gate->{$method}(...$arguments);
        }
    });
}

function finProtectorNoticeAsRoot(): bool
{
    return function_exists('posix_geteuid') && posix_geteuid() === 0;
}

/**
 * The ground of a case twin: a name column that takes two spellings that
 * differ by case for one name. On SQLite a column of its own stands in for
 * a server's collation, as in WriterTest.php. Where the run's database
 * tells the two apart, the test is skipped and says so.
 */
function finProtectorNoticeFoldsCase(): void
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

// ---- the two sentences ----------------------------------------------------------------------------------------------

it('says how many resources a run closes and how many roles hold one of their permissions', function (): void {
    [, , , $postKeys] = finProtectorNoticeHost();

    // One of three roles holds one of the keys' rows before the run. The run creates the other rows.
    finProtectorNoticeRoles(['editor' => [$postKeys['view']], 'manager' => [], 'auditor' => []]);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([
            'This run closes 2 resources that were open to every panel user.',
            '1 of 3 roles holds at least one of their permissions.',
        ]);
});

it('writes one resource and several roles in their own forms', function (int $holders, int $roles, string $said): void {
    $tree = HostTree::make();
    $keys = finProtectorKeysOf($tree, $tree->resource($tree->model('Models\\Post'), only: ['viewAny', 'view']));

    $holds = [];

    for ($number = 1; $number <= $roles; $number++) {
        $holds['role-'.$number] = $number <= $holders ? [$keys['viewAny']] : [];
    }

    finProtectorNoticeRoles($holds);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($dry))->toBe(['A run would close 1 resource that is open to every panel user.', $said]);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe(['This run closes 1 resource that was open to every panel user.', $said]);
})->with([
    'two of three roles' => [2, 3, '2 of 3 roles hold at least one of their permissions.'],
    'one of three roles' => [1, 3, '1 of 3 roles holds at least one of their permissions.'],
    'three of three roles' => [3, 3, '3 of 3 roles hold at least one of their permissions.'],
    'the one role there is' => [1, 1, '1 of 1 role holds at least one of their permissions.'],
]);

it('says plainly when no role holds any of the permissions', function (bool $roles): void {
    [, , , $postKeys] = finProtectorNoticeHost();

    if ($roles) {
        // The row is there and nobody holds it. One role holds a row that is no key of the closed resources.
        finProtectorNoticeRow($postKeys['viewAny']);
        finProtectorNoticeRoles(['editor' => [], 'manager' => ['reports.export']]);
    }

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(2, dry: true), 'No role holds any of their permissions.']);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(2), 'No role holds any of their permissions.']);
})->with([
    'roles that hold none of them' => [true],
    'no role at all' => [false],
]);

it('stands after the fresh process\'s sentence and before the count', function (): void {
    [, , , $postKeys] = finProtectorNoticeHost();

    finProtectorNoticeRoles(['editor' => [$postKeys['view']], 'manager' => []]);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    // A dry run asks no fresh process: the notice follows the last line of the plans and stands before the closing lines.
    expect($exit)->toBe(0)
        ->and(array_slice($dry, -5))->toBe([
            'Rows web 3 would be created',
            'A run would close 2 resources that are open to every panel user.',
            '1 of 2 roles holds at least one of their permissions.',
            'Dry run: nothing was written.',
            '2 models: 2 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped.',
        ]);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(array_slice($lines, -5))->toBe([
            'Rows web 3 created',
            'Laravel resolves the written policy for 2 of 2 models.',
            'This run closes 2 resources that were open to every panel user.',
            '1 of 2 roles holds at least one of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ]);
});

it('says the same before anything is written, in a dry run', function (): void {
    [$tree, , , $postKeys] = finProtectorNoticeHost();

    finProtectorNoticeRoles(['editor' => [$postKeys['view']], 'manager' => [], 'auditor' => []]);

    Process::fake(['*' => static fn () => Process::result('')]);

    $before = $tree->hash();
    $rows = DB::table('permissions')->count();

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([
            'A run would close 2 resources that are open to every panel user.',
            '1 of 3 roles holds at least one of their permissions.',
        ])
        // Nothing is written: no file, no row, and no process is started.
        ->and($tree->hash())->toBe($before)
        ->and(DB::table('permissions')->count())->toBe($rows);

    Process::assertNothingRan();
});

it('names the roles that hold none under -v, and only there', function (): void {
    [, , , $postKeys] = finProtectorNoticeHost();

    finProtectorNoticeRoles(['manager' => [], 'editor' => [$postKeys['view']], 'auditor' => []]);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $counts = ['1 of 3 roles holds at least one of their permissions.'];
    $names = 'Roles that hold none: auditor, manager.';

    [, $dry] = finProtectorGenerate(['--dry-run' => true]);
    [, $loud] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    expect(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(2, dry: true), ...$counts])
        ->and(finProtectorNoticeOf($loud))->toBe([finProtectorNoticeCloses(2, dry: true), ...$counts, $names])
        // The names stand under the count of the roles and before the closing lines.
        ->and($loud[array_search($names, $loud, true) + 1])->toBe('Dry run: nothing was written.');

    [, $lines] = finProtectorGenerate(['-v' => true]);

    expect(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(2), ...$counts, $names]);
});

it('names no role under -v where every role holds one, and where there is none', function (bool $roles): void {
    [, , , $postKeys, $orderKeys] = finProtectorNoticeHost();

    if ($roles) {
        finProtectorNoticeRoles(['editor' => [$postKeys['view']], 'manager' => [$orderKeys['viewAny']]]);
    }

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([
            finProtectorNoticeCloses(2),
            $roles ? '2 of 2 roles hold at least one of their permissions.' : 'No role holds any of their permissions.',
        ]);
})->with([
    'every role holds one' => [true],
    'no role at all' => [false],
]);

it('leaves the second sentence out with the reason where the tables are missing', function (string $case): void {
    finProtectorNoticeHost();

    if ($case === 'no tables') {
        Schema::disableForeignKeyConstraints();

        foreach (['role_has_permissions', 'model_has_permissions', 'model_has_roles', 'permissions', 'roles'] as $table) {
            Schema::drop($table);
        }

        Schema::enableForeignKeyConstraints();

        $reason = 'the permission tables are missing';
    } else {
        // A host's permission model on a connection whose database is not there.
        config()->set('database.connections.gone', ['driver' => 'sqlite', 'database' => '/nonexistent/fin-protector-notice.sqlite', 'prefix' => '']);

        $elsewhere = new class extends Permission
        {
            protected $connection = 'gone';
        };

        app(PermissionRegistrar::class)->setPermissionClass($elsewhere::class);

        $reason = rtrim((string) app(PermissionRows::class)->state()[1], '.');
    }

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and($reason)->not->toBe('')
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(2, dry: true), "The roles were not counted: {$reason}."]);

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    // The files are written and the rows are not, which is the run's exit code. What the files close is said all the same.
    expect($exit)->toBe(1)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(2), "The roles were not counted: {$reason}."]);
})->with([
    'no tables' => ['no tables'],
    'no database' => ['no database'],
]);

it('says that the roles were not counted where the role table cannot be read', function (): void {
    [, , , $postKeys] = finProtectorNoticeHost();

    finProtectorNoticeRow($postKeys['view']);

    // The rows are there, and the roles are not: the count's own query fails.
    Schema::disableForeignKeyConstraints();
    Schema::drop('role_has_permissions');
    Schema::drop('model_has_roles');
    Schema::drop('roles');
    Schema::enableForeignKeyConstraints();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    $said = finProtectorNoticeOf($lines);

    // Nothing is thrown at the end of a run that wrote its files: the sentence carries the database's own words.
    expect($exit)->toBe(0)
        ->and($said)->toHaveCount(2)
        ->and($said[0])->toBe(finProtectorNoticeCloses(2))
        ->and($said[1])->toStartWith('The roles were not counted: ')->toEndWith('.')->toContain('roles');
});

// ---- what is counted ------------------------------------------------------------------------------------------------

it('does not count a policy that is written and not in force', function (string $case, ?int $closes, ?string $line, int $ends): void {
    [$tree, $post, $order] = finProtectorNoticeHost();

    $orderPolicy = $tree->root.'Policies\\OrderPolicy';

    finProtectorRowsInPlace();

    finProtectorFreshProcess(match ($case) {
        'no policy for one of the two' => finProtectorPoliciesAtTheirPlace([$order => finProtectorStateFor($order)]),
        'no policy for both' => static fn (): string => finProtectorStateFor($post).finProtectorStateFor($order).finProtectorStateDone(),
        'the written class, loaded from another file' => finProtectorPoliciesAtTheirPlace([$order => finProtectorStateFor($order, $orderPolicy, $tree->path('modules/shop/OrderPolicy.php'), ['viewAny', 'view'])]),
        'the written class, loaded from no file' => finProtectorPoliciesAtTheirPlace([$order => finProtectorStateFor($order, $orderPolicy, null, ['viewAny', 'view'])]),
        'another class' => finProtectorPoliciesAtTheirPlace([$order => finProtectorStateFor($order, 'Billing\\Policies\\OrderPolicy', '/opt/billing/OrderPolicy.php', ['viewAny', 'view'])]),
        'a model the process never answered for' => static fn (): string => finProtectorStateFor($post, $tree->root.'Policies\\PostPolicy', $tree->path('app/Policies/PostPolicy.php')).finProtectorStateDone(),
        'in force, with a method that cannot be called' => finProtectorPoliciesAtTheirPlace([$order => finProtectorStateFor($order, $orderPolicy, $tree->path('app/Policies/OrderPolicy.php'), ['viewAny'])]),
    });

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe($ends)
        ->and(finProtectorNoticeOf($lines))->toBe($closes === null ? [] : [finProtectorNoticeCloses($closes), 'No role holds any of their permissions.']);

    if ($line !== null) {
        // The run's own line for the model and the notice say the same.
        expect(implode("\n", $lines))->toContain(str_replace('{order}', $order, $line));
    }
})->with([
    'no policy for one of the two' => ['no policy for one of the two', 1, 'Not in force app/Policies/OrderPolicy.php Laravel gives no policy for {order}', 0],
    'no policy for both' => ['no policy for both', null, 'Laravel resolves the written policy for 0 of 2 models.', 0],
    'the written class, loaded from another file' => ['the written class, loaded from another file', 1, 'Not in force app/Policies/OrderPolicy.php Laravel loads', 0],
    'the written class, loaded from no file' => ['the written class, loaded from no file', 1, 'Not in force app/Policies/OrderPolicy.php Laravel loads', 0],
    'another class' => ['another class', 1, 'Not in force app/Policies/OrderPolicy.php Laravel gives Billing\\Policies\\OrderPolicy', 0],
    'a model the process never answered for' => ['a model the process never answered for', 1, 'Not checked app/Policies/OrderPolicy.php', 0],
    'in force, with a method that cannot be called' => ['in force, with a method that cannot be called', 2, 'Not callable app/Policies/OrderPolicy.php view', 1],
]);

it('says what a run closes that only lists a provider that was there', function (): void {
    $tree = HostTree::make();
    $prefix = "Acme{$tree->id}\\Media\\";
    $media = $tree->packageModel('acme/media', $prefix, 'Models\\Media');
    $video = $tree->packageModel('acme/media', $prefix, 'Models\\Video');
    $mediaKeys = finProtectorKeysOf($tree, $tree->resource($media, only: ['viewAny', 'view']));
    $videoKeys = finProtectorKeysOf($tree, $tree->resource($video, only: ['viewAny', 'view']));

    $mediaPolicy = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';
    $videoPolicy = $tree->root.'Policies\\Vendor\\Media\\VideoPolicy';
    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    // The policy files are there, and so is the provider with both calls. Nothing lists it.
    finProtectorNoticePolicyOnDisk($tree, $media, $mediaPolicy, $mediaKeys);
    finProtectorNoticePolicyOnDisk($tree, $video, $videoPolicy, $videoKeys);

    $tree->provider(finProtectorNoticeProvider($tree, finProtectorNoticeCall($media, $mediaPolicy).finProtectorNoticeCall($video, $videoPolicy)));

    finProtectorRowsInPlace();
    finProtectorNoticeRoles(['curator' => [$mediaKeys['viewAny']], 'guest' => []]);

    finProtectorFreshProcess(finProtectorNoticeFresh($tree, [], [$media, $video]));

    $roles = '1 of 2 roles holds at least one of their permissions.';

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($dry)->toContain("Would list {$provider} bootstrap/providers.php")
        ->and(finProtectorNoticeOf($dry))->toBe(['A run would close 2 resources that are open to every panel user.', $roles]);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);

    [$exit, $lines] = finProtectorGenerate();

    // The run wrote no policy file and no call, and starts the fresh process all the same: the entry is what brings both policies into force.
    expect($exit)->toBe(0)
        ->and($lines)->toContain("Listed {$provider} bootstrap/providers.php", 'Laravel resolves the written policy for 2 of 2 models.')
        ->and(implode("\n", $lines))->not->toContain('Created')->not->toContain('Registered')
        ->and(finProtectorNoticeOf($lines))->toBe(['This run closes 2 resources that were open to every panel user.', $roles]);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('prints the same two counts in a dry run and in the real run after it', function (string $case, int $closes, ?string $roles, int $ends = 0): void {
    if (str_contains($case, 'read-only') && finProtectorNoticeAsRoot()) {
        $this->markTestSkipped('root writes to a read-only file and folder');
    }

    $tree = HostTree::make();
    $prefix = "Acme{$tree->id}\\Media\\";
    $post = $tree->model('Models\\Post');
    $media = $tree->packageModel('acme/media', $prefix, 'Models\\Media');

    $keys = [
        $post => finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view'])),
        $media => finProtectorKeysOf($tree, $tree->resource($media, only: ['viewAny', 'view'])),
    ];

    $postPolicy = $tree->root.'Policies\\PostPolicy';
    $mediaPolicy = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';
    $videoPolicy = $tree->root.'Policies\\Vendor\\Media\\VideoPolicy';
    $oldPolicy = $tree->root.'Policies\\MediaPolicy';
    $providerFile = $tree->path('app/Providers/ProtectorPolicyServiceProvider.php');
    $list = $tree->path('bootstrap/providers.php');

    // A second model of the package, for the cases of a later run: the first model's policy is in force there, and this one has none.
    $later = in_array($case, [
        'a later run that adds a call for a second package\'s model',
        'a provider that names another class for one package\'s model and is listed for a second model\'s call',
        'no bootstrap/providers.php and a provider the application loads, on a later run that adds a call',
        'a cached config that does not list a provider the application has loaded all the same, on a later run that adds a call',
    ], true);

    $video = null;

    if ($later) {
        $video = $tree->packageModel('acme/media', $prefix, 'Models\\Video');

        $keys[$video] = finProtectorKeysOf($tree, $tree->resource($video, only: ['viewAny', 'view']));
    }

    $state = [];
    $held = null;

    // The app model's policy, written and in force as Laravel finds it by name.
    $postInForce = static fn (): string => finProtectorNoticePolicyOnDisk($tree, $post, $postPolicy, $keys[$post]);

    // The first package model's policy, written, with its call in the provider, and in force as a process that loads the provider has it.
    $mediaInForce = static function () use ($tree, $media, $mediaPolicy, $keys): void {
        finProtectorNoticePolicyOnDisk($tree, $media, $mediaPolicy, $keys[$media]);

        $tree->provider(finProtectorNoticeProvider($tree, finProtectorNoticeCall($media, $mediaPolicy)));

        Gate::policy($media, $mediaPolicy);
    };

    match ($case) {
        'a first run' => null,
        'a later run that adds a call for a second package\'s model' => [$postInForce(), $mediaInForce(), $tree->providers(finProtectorNoticeListed($tree))],
        'a run that only lists the provider' => [
            $postInForce(),
            finProtectorNoticePolicyOnDisk($tree, $media, $mediaPolicy, $keys[$media]),
            $tree->provider(finProtectorNoticeProvider($tree, finProtectorNoticeCall($media, $mediaPolicy))),
        ],
        'an old file that takes the model, registered' => finProtectorNoticeOldPolicy($tree, $media, $keys[$media]),
        // The old file takes the model as its record, uses a trait of the tree's own and lacks a declared method: nothing is added to it.
        'an old file registered while its add is refused' => [
            $tree->policy('Policies\\Concerns\\DeletesRecords', "<?php\n\nnamespace {$tree->root}Policies\\Concerns;\n\ntrait DeletesRecords\n{\n}\n"),
            finProtectorNoticeOldPolicy($tree, $media, ['view' => $keys[$media]['view']], $tree->root.'Policies\\Concerns\\DeletesRecords'),
        ],
        'a cached config that does not list the provider' => [$tree->cachedConfig(listsProvider: false), $state = ['hidden' => true]],
        'a cached config that lists the provider' => [
            $tree->provider(finProtectorNoticeProvider($tree, "        \$this->loadViewsFrom(__DIR__, 'shop');\n")),
            $tree->providers(finProtectorNoticeListed($tree)),
            $tree->cachedConfig(listsProvider: true),
        ],
        // The map was built when the package model's policy and the provider were there: it holds both, and lacks the policy this run creates.
        'a class map that lacks the app model\'s new policy' => [
            $held = [
                $mediaPolicy => finProtectorNoticePolicyOnDisk($tree, $media, $mediaPolicy, $keys[$media]),
                $tree->providerClass() => $tree->provider(finProtectorNoticeProvider($tree, "        \$this->loadViewsFrom(__DIR__, 'shop');\n")),
            ],
            $state = ['lacks' => [$postPolicy]],
        ],
        // The map was built when the package model's policy was there and the provider was not: it lacks every class this run creates.
        'a class map that lacks the provider\'s class' => [
            $held = [$mediaPolicy => finProtectorNoticePolicyOnDisk($tree, $media, $mediaPolicy, $keys[$media])],
            $state = ['lacks' => [$postPolicy, $tree->providerClass()]],
        ],
        'a class map that lacks every class the run writes' => [$held = [], $state = ['lacks' => [$postPolicy, $mediaPolicy, $tree->providerClass()]]],
        'a call that cannot be written' => $tree->provider(finProtectorNoticeProvider($tree, "        if (! \$this->app->isLocal()) {\n            return;\n        }\n")),
        'an entry that cannot be written' => $tree->providers("<?php\n\nreturn array_merge([\n    {$tree->root}Providers\\AppServiceProvider::class,\n], []);\n"),
        'no bootstrap/providers.php' => $tree->withoutProviders(),
        'a provider\'s file that is read-only' => chmod($tree->provider(finProtectorNoticeProvider($tree, "        \$this->loadViewsFrom(__DIR__, 'shop');\n")), 0440),
        'a provider\'s folder that is read-only, with no provider file' => chmod($tree->path('app/Providers'), 0555),
        'a list that is read-only' => chmod($list, 0440),
        'a provider that names another class for one package\'s model and is listed for a second model\'s call' => [
            $tree->policy('Policies\\MediaRules', finProtectorPolicyCode($tree->root.'Policies\\MediaRules', finProtectorMethods($keys[$media]), [User::class])),
            $tree->provider(finProtectorNoticeProvider($tree, "        Gate::policy(\\{$media}::class, \\{$tree->root}Policies\\MediaRules::class);\n")),
        ],
        'no bootstrap/providers.php and a provider the application loads, on a later run that adds a call' => [
            $mediaInForce(),
            $tree->withoutProviders(),
            $tree->loadedProvider(),
            $state = ['loaded' => true],
        ],
        'a cached config that does not list a provider the application has loaded all the same, on a later run that adds a call' => [
            $mediaInForce(),
            $tree->providers(finProtectorNoticeListed($tree)),
            $tree->cachedConfig(listsProvider: false),
            $tree->loadedProvider(),
            $state = ['hidden' => true, 'loaded' => true],
        ],
    };

    // Two roles hold a row of the app model's resource, one a row of the first package model's, four a row of the second's, and one holds none: each count below says which resources it was made over.
    finProtectorNoticeRoles([
        'editor' => [$keys[$post]['viewAny']],
        'publisher' => [$keys[$post]['viewAny']],
        'curator' => [$keys[$media]['viewAny']],
        'guest' => [],
        ...($video === null ? [] : array_fill_keys(['clerk-1', 'clerk-2', 'clerk-3', 'clerk-4'], [$keys[$video]['viewAny']])),
    ]);

    // A policy an old file holds for the package's model is the class the provider names for it.
    finProtectorFreshProcess(finProtectorNoticeFresh($tree, [$post => $postPolicy], [$media, ...($video === null ? [] : [$video])], $state));

    $run = static fn (array $parameters): array => $held === null
        ? finProtectorGenerate($parameters)
        : finProtectorNoticeUnderClassMap($tree, $held, static fn (): array => finProtectorGenerate($parameters));

    $before = $tree->hash();

    [$exit, $dry] = $run(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($tree->hash())->toBe($before)
        ->and(finProtectorNoticeOf($dry))->toBe($closes === 0 ? [] : [finProtectorNoticeCloses($closes, dry: true), $roles]);

    [$exit, $real] = $run([]);

    // The real run counts by what the fresh process found, which is told from the files and not from the plan.
    expect($exit)->toBe($ends)
        ->and(finProtectorNoticeOf($real))->toBe($closes === 0 ? [] : [finProtectorNoticeCloses($closes), $roles]);

    if (str_starts_with($case, 'a provider that names another class')) {
        // The model whose call names another class is not asked about, though the listed provider now gives that class for it.
        expect(implode("\n", $real))->not->toContain('Not in force')
            ->and($real)->toContain('Laravel resolves the written policy for 2 of 2 models.');
    }

    if (str_starts_with($case, 'a cached config that does not list a provider the application has loaded')) {
        expect(implode("\n", $dry).implode("\n", $real))->not->toContain('the config is cached');
    }

    if (str_starts_with($case, 'an old file')) {
        // The old file is what the run registered: no second policy was written for the model.
        expect(file_exists($tree->path('app/Policies/Vendor')))->toBeFalse()
            ->and((string) file_get_contents($providerFile))->toContain(finProtectorNoticeCall($media, $oldPolicy));
    }
})->with([
    'a first run' => ['a first run', 2, '3 of 4 roles hold at least one of their permissions.'],
    'a later run that adds a call for a second package\'s model' => ['a later run that adds a call for a second package\'s model', 1, '4 of 8 roles hold at least one of their permissions.'],
    'a run that only lists the provider' => ['a run that only lists the provider', 1, '1 of 4 roles holds at least one of their permissions.'],
    'an old file that takes the model, registered' => ['an old file that takes the model, registered', 2, '3 of 4 roles hold at least one of their permissions.'],
    'an old file registered while its add is refused' => ['an old file registered while its add is refused', 2, '3 of 4 roles hold at least one of their permissions.', 1],
    'a cached config that does not list the provider' => ['a cached config that does not list the provider', 1, '2 of 4 roles hold at least one of their permissions.'],
    'a cached config that lists the provider' => ['a cached config that lists the provider', 2, '3 of 4 roles hold at least one of their permissions.'],
    'a class map that lacks the app model\'s new policy' => ['a class map that lacks the app model\'s new policy', 1, '1 of 4 roles holds at least one of their permissions.'],
    'a class map that lacks the provider\'s class' => ['a class map that lacks the provider\'s class', 0, null],
    'a class map that lacks every class the run writes' => ['a class map that lacks every class the run writes', 0, null],
    'a call that cannot be written' => ['a call that cannot be written', 1, '2 of 4 roles hold at least one of their permissions.'],
    'an entry that cannot be written' => ['an entry that cannot be written', 1, '2 of 4 roles hold at least one of their permissions.'],
    'no bootstrap/providers.php' => ['no bootstrap/providers.php', 1, '2 of 4 roles hold at least one of their permissions.'],
    'a provider\'s file that is read-only' => ['a provider\'s file that is read-only', 1, '2 of 4 roles hold at least one of their permissions.'],
    'a provider\'s folder that is read-only, with no provider file' => ['a provider\'s folder that is read-only, with no provider file', 1, '2 of 4 roles hold at least one of their permissions.'],
    'a list that is read-only' => ['a list that is read-only', 1, '2 of 4 roles hold at least one of their permissions.'],
    'a provider that names another class for one package\'s model and is listed for a second model\'s call' => ['a provider that names another class for one package\'s model and is listed for a second model\'s call', 2, '6 of 8 roles hold at least one of their permissions.'],
    'no bootstrap/providers.php and a provider the application loads, on a later run that adds a call' => ['no bootstrap/providers.php and a provider the application loads, on a later run that adds a call', 2, '6 of 8 roles hold at least one of their permissions.'],
    'a cached config that does not list a provider the application has loaded all the same, on a later run that adds a call' => ['a cached config that does not list a provider the application has loaded all the same, on a later run that adds a call', 2, '6 of 8 roles hold at least one of their permissions.'],
]);

it('leaves a waiting model and a blocked one out of both counts and still says why on the model\'s line', function (string $case, string $dryLine, string $realLine): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($post, only: ['viewAny', 'view']);
    $tree->resource($media, only: ['viewAny', 'view']);

    $policy = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';
    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $state = [];

    match ($case) {
        'a model that waits for the config' => [$tree->cachedConfig(listsProvider: false), $state = ['hidden' => true]],
        'a call that cannot be written' => $tree->provider(finProtectorNoticeProvider($tree, "        if (! \$this->app->isLocal()) {\n            return;\n        }\n")),
        'an entry that cannot be written' => $tree->withoutProviders(),
    };

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorNoticeFresh($tree, [$post => $tree->root.'Policies\\PostPolicy'], [$media], $state));

    $fill = static fn (string $line): string => strtr($line, ['{media}' => $media, '{policy}' => $policy, '{provider}' => $provider, '{class}' => $tree->providerClass()]);

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    // The package's model is named with what holds it up, and the notice counts the app model alone.
    expect($exit)->toBe(0)
        ->and($dry)->toContain($fill($dryLine))
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(1, dry: true), 'No role holds any of their permissions.']);

    [$exit, $real] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($real)->toContain($fill($realLine), "Not in force app/Policies/Vendor/Media/MediaPolicy.php Laravel gives no policy for {$media}".($case === 'a model that waits for the config' ? ': run php artisan config:cache' : ''))
        ->and(finProtectorNoticeOf($real))->toBe([finProtectorNoticeCloses(1), 'No role holds any of their permissions.']);
})->with([
    'a model that waits for the config' => [
        'a model that waits for the config',
        'Would register {media} {policy} in {provider}; the config is cached: run php artisan config:cache',
        'Registered {media} {policy} in {provider}; the config is cached: run php artisan config:cache',
    ],
    'a call that cannot be written' => [
        'a call that cannot be written',
        'Not registered {media} {provider}: boot() returns before its end: add Gate::policy(\\{media}::class, \\{policy}::class); to a provider\'s boot()',
        'Not registered {media} {provider}: boot() returns before its end: add Gate::policy(\\{media}::class, \\{policy}::class); to a provider\'s boot()',
    ],
    'an entry that cannot be written' => [
        'an entry that cannot be written',
        'Not listed {provider} there is no bootstrap/providers.php: add {class}::class to the providers list in config/app.php',
        'Not listed {provider} there is no bootstrap/providers.php: add {class}::class to the providers list in config/app.php',
    ],
]);

it('says in a dry run that what a run would close could not be counted where the host\'s guess could not be read', function (bool $found): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $postKeys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));

    $tree->resource($media, only: ['viewAny', 'view']);

    finProtectorNoticeRoles(['editor' => [$postKeys['view']], 'manager' => []]);

    // The host has a guess of its own, and keeps a Gate of its own class around Laravel's: the guess cannot be read from it.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $found ? str_replace('\\Models\\', '\\Policies\\', $class).'Policy' : $class.'Rules');

    finProtectorNoticeForeignGate();

    finProtectorFreshProcess(finProtectorNoticeFresh($tree, [$post => $tree->root.($found ? 'Policies\\PostPolicy' : 'Models\\PostRules')], [$media]));

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    // No number and no sentence about the roles, though the package's model beside it would count: a number the real run may not repeat is worse than none.
    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($dry))->toBe(['What a run would close could not be counted: the host\'s policy guess could not be read.']);

    [$exit, $real] = finProtectorGenerate();

    // The real run counts by the fresh process, which knows what the guess finds.
    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($real))->toBe($found
            ? ['This run closes 2 resources that were open to every panel user.', '1 of 2 roles holds at least one of their permissions.']
            : ['This run closes 1 resource that was open to every panel user.', 'No role holds any of their permissions.']);
})->with([
    'the guess finds the new policy' => [true],
    'the guess does not find it' => [false],
]);

it('gives the dry run its number under a guess that cannot be read where no app model gets its first policy at its target', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($media, only: ['viewAny', 'view']);

    finProtectorNoticeForeignGate();

    Process::fake(['*' => static fn () => Process::result('')]);

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    // A package's model never needs the guess: its policy comes into force by its call.
    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(1, dry: true), 'No role holds any of their permissions.']);
});

it('says nothing of a policy that is there, is not in force and gets no call', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));

    // The policy is at the model's target and complete. The host's guess does not give it, and cannot be read: the run leaves the model as it is.
    finProtectorNoticePolicyOnDisk($tree, $post, $tree->root.'Policies\\PostPolicy', $keys);

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    finProtectorNoticeForeignGate();

    finProtectorRowsInPlace();

    Process::fake(['*' => static fn () => Process::result('')]);

    $before = $tree->hash();

    foreach ([['--dry-run' => true, '-v' => true], ['-v' => true]] as $parameters) {
        [$exit, $lines] = finProtectorGenerate($parameters);

        // The run creates nothing and registers nothing, so nothing closes, and the dry run has nothing it could not count either.
        expect($exit)->toBe(0)
            ->and($lines[0])->toStartWith('Kept app/Policies/PostPolicy.php ')
            ->and(finProtectorNoticeOf($lines))->toBe([])
            ->and($tree->hash())->toBe($before);
    }

    Process::assertNothingRan();
});

it('does not count a resource that only gets methods added', function (): void {
    [$tree, $post, , $postKeys] = finProtectorNoticeHost();

    // The first model's policy is in force and lacks a method. The second model has none.
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => $postKeys['viewAny']]), [User::class]));

    finProtectorRowsInPlace();
    finProtectorNoticeRoles(['editor' => [$postKeys['viewAny']], 'manager' => []]);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    // One resource, and the roles are asked about its keys alone: the role that holds a key of the other resource is not counted.
    expect($exit)->toBe(0)
        ->and(Gate::getPolicyFor($post))->not->toBeNull()
        ->and($dry)->toContain('Would add app/Policies/PostPolicy.php view')
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(1, dry: true), 'No role holds any of their permissions.']);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Added app/Policies/PostPolicy.php view', 'Laravel resolves the written policy for 2 of 2 models.')
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(1), 'No role holds any of their permissions.']);
});

it('says nothing where every model had a policy', function (bool $complete): void {
    [$tree, , , $postKeys, $orderKeys] = finProtectorNoticeHost();

    // Both policies are in force: complete, or each lacking a method the run adds.
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods($complete ? $postKeys : ['viewAny' => $postKeys['viewAny']]), [User::class]));
    $tree->policy('Policies\\OrderPolicy', finProtectorPolicyCode($tree->root.'Policies\\OrderPolicy', finProtectorMethods($complete ? $orderKeys : ['viewAny' => $orderKeys['viewAny']]), [User::class]));

    finProtectorRowsInPlace();
    finProtectorNoticeRoles(['editor' => [$postKeys['viewAny']], 'manager' => []]);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    foreach ([['--dry-run' => true, '-v' => true], ['-v' => true]] as $parameters) {
        [$exit, $lines] = finProtectorGenerate($parameters);

        expect($exit)->toBe(0)
            ->and(finProtectorNoticeOf($lines))->toBe([])
            ->and(implode("\n", $lines))->not->toContain('closes')->not->toContain('would close')->not->toContain('roles');
    }
})->with([
    'policies that are complete' => [true],
    'policies the run adds a method to' => [false],
]);

it('counts a model once for each resource that shows it', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));

    // One model, shown by one resource class on both panels and by a second class on the first: three screens that were open.
    $tree->resource($post, only: ['viewAny', 'view'], panel: 'counter');
    $tree->resource($post, only: ['viewAny', 'view'], as: 'Archive\\PostResource');

    finProtectorNoticeRoles(['editor' => [$keys['view']], 'manager' => []]);
    finProtectorNoticeRoles(['teller' => [$keys['viewAny']], 'cashier' => []], 'counter');

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $roles = '2 of 4 roles hold at least one of their permissions.';

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(end($dry))->toStartWith('1 model: 1 to create')
        ->and(finProtectorNoticeOf($dry))->toBe(['A run would close 3 resources that are open to every panel user.', $roles]);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Laravel resolves the written policy for 1 of 1 models.')
        ->and(finProtectorNoticeOf($lines))->toBe(['This run closes 3 resources that were open to every panel user.', $roles]);
});

it('says nothing of a model that only a strict panel shows: a missing policy refuses everyone there, so the run closes nothing', function (): void {
    Filament::getPanel('counter')->strictAuthorization();

    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view'], panel: 'counter'), 'counter');

    finProtectorNoticeRoles(['teller' => [$keys['viewAny']], 'cashier' => []], 'counter');

    FinProtector::forget();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and($dry)->toContain('Would create app/Policies/PostPolicy.php 2 methods')
        ->and(finProtectorNoticeOf($dry))->toBe([]);

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Created app/Policies/PostPolicy.php 2 methods', 'Laravel resolves the written policy for 1 of 1 models.')
        ->and(finProtectorNoticeOf($lines))->toBe([]);
});

it('counts a model on a strict and a plain panel once, for the plain panel, and asks that panel\'s roles alone', function (): void {
    Filament::getPanel('counter')->strictAuthorization();

    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));

    $tree->resource($post, only: ['viewAny', 'view'], panel: 'counter');

    finProtectorNoticeRoles(['editor' => [$keys['view']], 'manager' => []]);
    finProtectorNoticeRoles(['teller' => [$keys['viewAny']], 'cashier' => []], 'counter');

    FinProtector::forget();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $roles = '1 of 2 roles holds at least one of their permissions.';

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(1, dry: true), $roles]);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(1), $roles]);
});

it('counts a model on plain panels alone, whatever another panel is', function (string $panel, ?string $strict): void {
    if ($strict !== null) {
        Filament::getPanel($strict)->strictAuthorization();
    }

    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'), only: ['viewAny', 'view'], panel: $panel);

    FinProtector::forget();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(1, dry: true), 'No role holds any of their permissions.']);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(1), 'No role holds any of their permissions.']);
})->with([
    'no panel is strict' => ['desk', null],
    'the default panel is strict and does not show it' => ['counter', 'desk'],
    'the other panel is strict and does not show it' => ['desk', 'counter'],
]);

it('does not count the package\'s own Roles resource, which a first policy opens', function (string $case, ?int $closes, ?string $roles): void {
    $tree = HostTree::make();

    // The role screen is on the desk panel, and the shipped role policy is off: the role model gets its generated policy and its call.
    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy(false));

    app(PermissionRegistry::class)->forget();

    $role = app(PermissionRegistrar::class)->getRoleClass();
    $rolePolicy = $tree->root.'Policies\\Vendor\\LaravelPermission\\RolePolicy';
    $screenKeys = finProtectorKeysOf($tree, RoleResource::class);
    $post = null;

    if ($case === 'beside an app model with no policy') {
        $post = $tree->model('Models\\Post');

        $postKeys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));
    }

    if ($case === 'beside a resource of the host\'s own for the role model') {
        $tree->resource($role, only: ['viewAny', 'view'], as: 'Access\\RoleResource');
    }

    expect($screenKeys)->not->toBe([]);

    // One role holds a key of the role screen, and with the app model one more holds a key of its resource.
    finProtectorNoticeRoles([
        'keeper' => [array_values($screenKeys)[0]],
        'guest' => [],
        ...($post === null ? [] : ['editor' => [$postKeys['view']]]),
    ]);

    finProtectorFreshProcess(finProtectorNoticeFresh($tree, $post === null ? [] : [$post => $tree->root.'Policies\\PostPolicy'], [$role]));

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($dry)->toContain("Would register {$role} {$rolePolicy} in {$provider}")
        ->and(finProtectorNoticeOf($dry))->toBe($closes === null ? [] : [finProtectorNoticeCloses($closes, dry: true), $roles]);

    [$exit, $lines] = finProtectorGenerate();

    // The role model's policy is written, registered and in force like any other: only the notice leaves the screen out.
    expect($exit)->toBe(0)
        ->and($lines)->toContain("Registered {$role} {$rolePolicy} in {$provider}", sprintf('Laravel resolves the written policy for %1$d of %1$d models.', $post === null ? 1 : 2))
        ->and(finProtectorNoticeOf($lines))->toBe($closes === null ? [] : [finProtectorNoticeCloses($closes), $roles]);
})->with([
    'alone' => ['alone', null, null],
    // The roles are counted on the app resource's keys alone: the role that holds a key of the role screen is not among the holders.
    'beside an app model with no policy' => ['beside an app model with no policy', 1, '1 of 3 roles holds at least one of their permissions.'],
    // A resource of the host's own for the role model was open like any other, and its keys are the role model's.
    'beside a resource of the host\'s own for the role model' => ['beside a resource of the host\'s own for the role model', 1, '1 of 2 roles holds at least one of their permissions.'],
]);

it('counts a registered old file as a first policy in force', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($media, only: ['viewAny', 'view']));
    $old = finProtectorNoticeOldPolicy($tree, $media, $keys);

    finProtectorRowsInPlace();
    finProtectorNoticeRoles(['curator' => [$keys['view']], 'guest' => []]);

    finProtectorFreshProcess(finProtectorNoticeFresh($tree, [], [$media]));

    $roles = '1 of 2 roles holds at least one of their permissions.';

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($dry)->toContain("Would register {$media} {$old} in app/Providers/ProtectorPolicyServiceProvider.php")
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(1, dry: true), $roles]);

    [$exit, $lines] = finProtectorGenerate();

    // The plan is a kept file: nothing was written to the policy, and the resource is closed by the call.
    expect($exit)->toBe(0)
        ->and(implode("\n", $lines))->not->toContain('Created')->not->toContain('Added')
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(1), $roles]);
});

it('counts a policy that is registered while its add is refused', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($media, only: ['viewAny', 'view']));
    $policy = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';

    // A policy at the model's own place that is written and not in force, extends a class of the app and lacks a declared method.
    $tree->policy('Policies\\BasePolicy', "<?php\n\nnamespace {$tree->root}Policies;\n\nclass BasePolicy\n{\n}\n");
    $tree->policy($policy, finProtectorPolicyCode($policy, finProtectorMethods(['viewAny' => $keys['viewAny']]), [User::class, $tree->root.'Policies\\BasePolicy'], 'extends BasePolicy'));

    finProtectorRowsInPlace();
    finProtectorNoticeRoles(['curator' => [$keys['view']], 'guest' => []]);

    finProtectorFreshProcess(finProtectorNoticeFresh($tree, [], [$media]));

    $roles = '1 of 2 roles holds at least one of their permissions.';
    $refused = "Skipped {$media} {$policy} is not in force and extends a class or uses a trait, so what it inherits cannot be read: nothing is added";

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($dry)->toContain($refused)
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(1, dry: true), $roles]);

    [$exit, $lines] = finProtectorGenerate();

    // The plan is skipped and carries its file: the policy's rules decide from this run on, beside the refusal's exit code.
    expect($exit)->toBe(1)
        ->and($lines)->toContain($refused, "Registered {$media} {$policy} in app/Providers/ProtectorPolicyServiceProvider.php")
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(1), $roles]);
});

// ---- what a dry run cannot know -------------------------------------------------------------------------------------

it('counts in the real run only what came into force where a write fails when it is made', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Shop\\Order');

    $tree->resource($post, only: ['viewAny', 'view']);
    $tree->resource($order, only: ['viewAny', 'view']);

    // The folder the second model's policy goes under is read-only. Policy files are not asked about beforehand.
    mkdir($tree->path('app/Policies/Shop'), 0777, true);
    chmod($tree->path('app/Policies/Shop'), 0555);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($dry))->toBe(['A run would close 2 resources that are open to every panel user.', 'No role holds any of their permissions.']);

    [$exit, $lines] = finProtectorGenerate();

    // The real run says what failed on a line of its own and ends with 1, and its notice counts what came into force.
    expect($exit)->toBe(1)
        ->and($lines)->toContain("Skipped {$order} not written: the folder is not writable")
        ->and(finProtectorNoticeOf($lines))->toBe(['This run closes 1 resource that was open to every panel user.', 'No role holds any of their permissions.']);
})->skip(fn (): bool => finProtectorNoticeAsRoot(), 'root writes to a read-only folder');

it('leaves a policy that does not load out of the real run\'s count', function (): void {
    [$tree, $post, $order] = finProtectorNoticeHost();

    $message = "Declaration of {$tree->root}Policies\\PostPolicy::view(object \$user): bool must be compatible with {$tree->root}Policies\\BasePolicy::view(object \$user, object \$record): bool";
    $started = 0;

    finProtectorRowsInPlace();

    // The first process ends on the first model's policy. The second is told to leave that model out, and reaches its end.
    finProtectorFreshProcess(static function () use ($tree, $post, $order, $message, &$started): string {
        $started++;

        if ($started === 1) {
            return json_encode(['asking' => $post], JSON_UNESCAPED_SLASHES)."\n"
                .json_encode(['died' => $post, 'message' => $message], JSON_UNESCAPED_SLASHES)."\n";
        }

        return finProtectorStateFor($order, $tree->root.'Policies\\OrderPolicy', $tree->path('app/Policies/OrderPolicy.php')).finProtectorStateDone();
    });

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($started)->toBe(0)
        ->and(finProtectorNoticeOf($dry))->toBe(['A run would close 2 resources that are open to every panel user.', 'No role holds any of their permissions.']);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toContain("Does not load app/Policies/PostPolicy.php {$message}")
        ->and(finProtectorNoticeOf($lines))->toBe(['This run closes 1 resource that was open to every panel user.', 'No role holds any of their permissions.']);
});

// ---- which roles ----------------------------------------------------------------------------------------------------

it('counts a role by the key\'s own row and not by a row in another spelling', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));

    finProtectorNoticeFoldsCase();

    $twin = strtoupper($keys['viewAny']);

    expect($twin)->not->toBe($keys['viewAny']);

    // One role holds only a row the database takes for the first key's name, in another spelling. One holds the second key's own row.
    $shouter = Role::create(['name' => 'shouter', 'guard_name' => 'web']);
    $shouter->givePermissionTo(Permission::create(['name' => $twin, 'guard_name' => 'web']));

    finProtectorNoticeRoles(['editor' => [$keys['view']]]);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $said = [
        '1 of 2 roles holds at least one of their permissions.',
        'Roles that hold none: shouter.',
    ];

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    // The generated policy asks for the key as it is spelled, and that role holds no row of that name.
    expect($exit)->toBe(0)
        ->and($dry)->toContain("Twin {$keys['viewAny']} stored as {$twin} on web: a check for {$keys['viewAny']} finds no row")
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(1, dry: true), ...$said]);

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(1), ...$said]);
});

it('counts a role by the rows that were there before the run: a role that is given a row the run creates is not counted', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'), only: ['viewAny', 'view']);

    $late = Role::create(['name' => 'latecomer', 'guard_name' => 'web']);

    // Another request gives the role each row in the moment the run makes it.
    Permission::created(static function (Permission $row) use ($late): void {
        $late->permissions()->attach($row->getKey());
    });

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    // The ids are those the plan read before any row was made. Read after the run, the role would count.
    expect($exit)->toBe(0)
        ->and($lines)->toContain('Rows web 2 created')
        ->and($late->permissions()->count())->toBe(2)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(1), 'No role holds any of their permissions.']);
});

it('counts only the roles of the guards whose panels offer the closed resources', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $ticket = $tree->model('Models\\Ticket');
    $postKeys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));
    $ticketKeys = finProtectorKeysOf($tree, $tree->resource($ticket, only: ['viewAny', 'view'], panel: 'counter'), 'counter');

    // The counter panel's one resource has its policy in force: nothing closes on that panel's guard.
    $tree->policy('Policies\\TicketPolicy', finProtectorPolicyCode($tree->root.'Policies\\TicketPolicy', finProtectorMethods($ticketKeys), [User::class]));

    finProtectorNoticeRoles(['editor' => [$postKeys['view']], 'manager' => []]);
    finProtectorNoticeRoles(['teller' => [$ticketKeys['view']], 'manager' => [], 'cashier' => []], 'counter');

    // A row of the closed resource's name on the other guard is another row: its holder is not counted either.
    Role::findByName('cashier', 'counter')->givePermissionTo(finProtectorNoticeRow($postKeys['view'], 'counter'));

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $said = ['1 of 2 roles holds at least one of their permissions.', 'Roles that hold none: manager.'];

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(1, dry: true), ...$said]);

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(1), ...$said]);
});

it('counts and names the roles of a guard on which none of the permissions has a row yet', function (): void {
    finProtectorNoticeHost();

    // No key of the two resources has a row before the run. One role holds a row of another name.
    finProtectorNoticeRoles(['manager' => [], 'editor' => ['reports.export']]);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $said = ['No role holds any of their permissions.', 'Roles that hold none: editor, manager.'];

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($dry))->toBe([finProtectorNoticeCloses(2, dry: true), ...$said]);

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    // The run made the rows, and nobody held one before it.
    expect($exit)->toBe(0)
        ->and($lines)->toContain('Rows web 4 created')
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(2), ...$said]);
});

it('names the roles that hold none guard by guard, each guard\'s by name', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $postKeys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));

    $tree->resource($order, only: ['viewAny', 'view'], panel: 'counter');

    // Both panels get a resource closed, so both guards' roles are counted, and each guard has a manager.
    finProtectorNoticeRoles(['editor' => [$postKeys['view']], 'manager' => [], 'auditor' => []]);
    finProtectorNoticeRoles(['manager' => [], 'teller' => []], 'counter');

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([
            finProtectorNoticeCloses(2),
            '1 of 5 roles holds at least one of their permissions.',
            // Guard by guard in the panels' order, by name within a guard. A name two guards have is two roles, and stands twice.
            'Roles that hold none: auditor, manager, manager, teller.',
        ]);
});

it('counts the roles of every team', function (): void {
    if (DB::getDriverName() !== 'sqlite') {
        $this->markTestSkipped('The teams case needs a role table with a team column. The MySQL run makes its tables once, without one.');
    }

    $tree = HostTree::make();
    $keys = finProtectorKeysOf($tree, $tree->resource($tree->model('Models\\Post'), only: ['viewAny', 'view']));

    // Spatie's teams as a host has them: a team column on the roles, a role's name unique within its team, and a current team.
    DB::statement('PRAGMA foreign_keys = OFF');
    DB::statement('DROP TABLE roles');
    DB::statement('CREATE TABLE roles (id integer primary key autoincrement, team_id integer, name varchar not null, guard_name varchar not null, created_at datetime, updated_at datetime, unique(team_id, name, guard_name))');

    config()->set('permission.teams', true);

    $registrar = app(PermissionRegistrar::class);
    $registrar->teams = true;
    $registrar->teamsKey = 'team_id';

    setPermissionsTeamId(1);

    $row = finProtectorNoticeRow($keys['view'])->getKey();

    foreach ([[1, 'editor', true], [2, 'editor', true], [2, 'guest', false]] as [$team, $name, $holds]) {
        $role = DB::table('roles')->insertGetId(['team_id' => $team, 'name' => $name, 'guard_name' => 'web']);

        if ($holds) {
            DB::table('role_has_permissions')->insert(['permission_id' => $row, 'role_id' => $role]);
        }
    }

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    // The current team is the first. The second team's roles are counted all the same.
    expect($exit)->toBe(0)
        ->and(getPermissionsTeamId())->toBe(1)
        ->and(finProtectorNoticeOf($lines))->toBe([
            finProtectorNoticeCloses(1),
            '2 of 3 roles hold at least one of their permissions.',
            'Roles that hold none: guest.',
        ]);
});

// ---- nothing is asked, nothing is remembered ------------------------------------------------------------------------

it('asks nothing', function (): void {
    [$tree, , , $postKeys] = finProtectorNoticeHost();

    finProtectorNoticeRoles(['editor' => [$postKeys['view']], 'manager' => []]);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $said = ['1 of 2 roles holds at least one of their permissions.'];

    // A run that may ask and a run that may not print the same: neither waits for an answer.
    [$exit, $asking] = finProtectorGenerate(['--dry-run' => true]);
    [$silentExit, $silent] = finProtectorGenerate(['--dry-run' => true, '--no-interaction' => true]);

    expect($exit)->toBe(0)
        ->and($silentExit)->toBe(0)
        ->and($asking)->toBe($silent)
        ->and(finProtectorNoticeOf($asking))->toBe([finProtectorNoticeCloses(2, dry: true), ...$said])
        ->and(implode("\n", $asking))->not->toContain('?');

    // The real run closes the resources without a word from anyone.
    [$exit, $lines, $printed] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(2), ...$said])
        ->and($printed)->not->toContain('?')
        ->and(is_file($tree->path('app/Policies/PostPolicy.php')))->toBeTrue()
        ->and(is_file($tree->path('app/Policies/OrderPolicy.php')))->toBeTrue();
});

it('remembers nothing: a second run says nothing, and a later run that closes another resource says it again', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post, only: ['viewAny', 'view']);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(1), 'No role holds any of their permissions.']);

    $written = $tree->hash();

    // The second run is a new process: Laravel finds the first run's policy.
    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    // Nothing closes, so nothing is said, and the run left nothing in the tree to tell a first run by.
    expect($exit)->toBe(0)
        ->and($lines)->toContain('Nothing to generate.')
        ->and(finProtectorNoticeOf($lines))->toBe([])
        ->and($tree->hash())->toBe($written);

    // A later run closes another resource, and says it again.
    $tree->resource($tree->model('Models\\Order'), only: ['viewAny', 'view']);

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(1), 'No role holds any of their permissions.']);
});

it('says nothing in production, and nothing with --rows', function (): void {
    [, , , $postKeys] = finProtectorNoticeHost();

    finProtectorNoticeRoles(['editor' => [$postKeys['view']], 'manager' => []]);

    Process::fake(['*' => static fn () => Process::result('')]);

    foreach ([['--rows' => true, '--dry-run' => true, '-v' => true], ['--rows' => true, '-v' => true]] as $parameters) {
        [$exit, $lines] = finProtectorGenerate($parameters);

        expect($exit)->toBe(0)
            ->and(finProtectorNoticeOf($lines))->toBe([]);
    }

    $this->app['env'] = 'production';

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    // Nothing is written in production, so nothing closes.
    expect($exit)->toBe(1)
        ->and($lines)->toContain('Production: no file was written.')
        ->and(finProtectorNoticeOf($lines))->toBe([]);

    // A dry run is a dry run wherever it runs: it says what a run that writes would close.
    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorNoticeOf($lines))->toBe([finProtectorNoticeCloses(2, dry: true), '1 of 2 roles holds at least one of their permissions.']);

    Process::assertNothingRan();
});

it('says that what the run closes could not be counted where the fresh process could not be asked', function (): void {
    [, , , $postKeys] = finProtectorNoticeHost();

    finProtectorNoticeRoles(['editor' => [$postKeys['view']], 'manager' => []]);

    finProtectorFreshProcess("PHP Warning: Module \"redis\" is already loaded in Unknown on line 0\n", 255, 'Could not open input file: artisan');

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    $reason = 'the process ended with exit code 255 and without its closing line: PHP Warning: Module "redis" is already loaded in Unknown on line 0';

    // The reason is the one of the sentence above it, and nothing is said about the roles: what closed is not known.
    expect($exit)->toBe(0)
        ->and(array_slice($lines, -4))->toBe([
            "The written policies could not be checked: {$reason}.",
            "What this run closes could not be counted: {$reason}.",
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
            'Still open: 2 errors, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(finProtectorNoticeOf($lines))->toBe(["What this run closes could not be counted: {$reason}."]);
});

it('says nothing of what could not be counted where the process was asked about no model that could close', function (bool $another): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $postKeys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));

    // The app model's policy is in force and lacks a method: the run adds it, and asks the fresh process about that model.
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => $postKeys['viewAny']]), [User::class]));

    if ($another) {
        // A package's model with no policy in force, whose call in the provider names another class: the run writes its policy and does not ask about it.
        $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
        $mediaKeys = finProtectorKeysOf($tree, $tree->resource($media, only: ['viewAny', 'view']));

        $tree->policy('Policies\\MediaRules', finProtectorPolicyCode($tree->root.'Policies\\MediaRules', finProtectorMethods($mediaKeys), [User::class]));
        $tree->provider(finProtectorNoticeProvider($tree, "        Gate::policy(\\{$media}::class, \\{$tree->root}Policies\\MediaRules::class);\n"));
    }

    finProtectorRowsInPlace();

    finProtectorFreshProcess('', 255, 'Could not open input file: artisan');

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Added app/Policies/PostPolicy.php view')
        ->and(implode("\n", $lines))->toContain('The written policies could not be checked: ')
        ->and(finProtectorNoticeOf($lines))->toBe([]);

    if ($another) {
        expect($lines)->toContain("Created app/Policies/Vendor/Media/MediaPolicy.php 2 methods; app/Providers/ProtectorPolicyServiceProvider.php names {$tree->root}Policies\\MediaRules for this model; a policy that only a panel registers is not seen from the console");
    }

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
})->with([
    'every model had a policy' => [false],
    'the one model with no policy is not asked about: its call names another class' => [true],
]);

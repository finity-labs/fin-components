<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\RowPlan;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\AnnualSummary;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\ColonKeys;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The row plan and its planner, with no command: which keys get a row on
 * which guard, what a plan carries, and what applying the plans writes.
 *
 * A host is a tree in the system's temporary folder. The harness has two
 * panels, desk on the web guard and counter on a guard of its own, so a
 * key's rows are told apart by guard.
 */

/**
 * The keys of the resources of the models named, as the config's default
 * format builds them, in the order a guard is offered them.
 *
 * @return list<string>
 */
function finProtectorRowPlanKeys(string ...$models): array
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
function finProtectorRowPlanStored(): array
{
    return DB::table('permissions')->orderBy('id')->get()->map(fn (object $row): string => $row->name.'@'.$row->guard_name)->all();
}

/**
 * The ground of a case twin: a name column that takes two spellings that
 * differ by case for one name. On SQLite a column of its own stands in for
 * a server's collation, as in WriterTest.php. Where the run's database
 * tells the two apart, the test is skipped and says so.
 */
function finProtectorRowPlanFoldsCase(): void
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
 * A host with one key the editor draws disabled for the reason given, and
 * what a plan for the web guard says of it.
 *
 * @return array{0: array<string, array{0: string, 1: string|int|null}>, 1: list<string>} the refused keys with their reason and detail, and the keys the guard is still offered
 */
function finProtectorRowPlanHostRefusing(string $reason): array
{
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $long = str_repeat('k', Builder::$defaultStringLength + 1);

    if ($reason === 'empty') {
        // This builder answers delete with nothing and throws for deleteAny.
        config()->set('fin-protector.resolvers', ['keys' => ColonKeys::class]);
    }

    config()->set('fin-protector.custom', match ($reason) {
        'character' => ['bad|key' => []],
        'length' => [$long => []],
        'case' => ['Export' => [], 'export' => []],
        default => [],
    });

    $tree->resource($post, keys: $reason === 'digits' ? ['view' => '123'] : []);

    return match ($reason) {
        'empty' => [['' => ['empty', null]], ['Create:Post', 'Update:Post', 'View:Post', 'ViewAny:Post']],
        'digits' => [['123' => ['digits', '123']], array_values(array_diff(finProtectorRowPlanKeys('post'), ['post.view']))],
        'character' => [['bad|key' => ['character', '|']], finProtectorRowPlanKeys('post')],
        'length' => [[$long => ['length', Builder::$defaultStringLength]], finProtectorRowPlanKeys('post')],
        default => [['Export' => ['case', 'export'], 'export' => ['case', 'Export']], finProtectorRowPlanKeys('post')],
    };
}

it('plans one row per offered key for the guard of each panel that offers it, and nothing on a guard no panel uses', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);
    $tree->resource($tree->model('Models\\Order'));
    $tree->resource($tree->model('Models\\Invoice'), panel: 'counter');
    $tree->resource($post, panel: 'counter');

    // The app's own default guard is one no panel is on.
    config()->set('auth.guards.api', ['driver' => 'session', 'provider' => 'users']);
    config()->set('auth.defaults.guard', 'api');

    $planner = app(RowPlanner::class);
    $plans = $planner->plan();

    expect($plans)->toEqual([
        new RowPlan('web', RowsState::Ready, null, due: finProtectorRowPlanKeys('order', 'post')),
        new RowPlan('counter', RowsState::Ready, null, due: finProtectorRowPlanKeys('invoice', 'post')),
    ])
        // The rows the role editor would create on a save of every box.
        ->and($plans[0]->due)->toBe(app(PermissionTree::class)->offered('web'))
        ->and($plans[1]->due)->toBe(app(PermissionTree::class)->offered('counter'))
        // What a plan holds before it is applied.
        ->and([$plans[0]->own, $plans[0]->twins, $plans[0]->refused, $plans[0]->created, $plans[0]->existed, $plans[0]->failed])->toBe([[], [], [], null, null, null]);

    $planner->apply($plans);

    $stored = finProtectorRowPlanStored();
    sort($stored, SORT_STRING);

    $expected = [
        ...array_map(fn (string $key): string => $key.'@web', finProtectorRowPlanKeys('order', 'post')),
        ...array_map(fn (string $key): string => $key.'@counter', finProtectorRowPlanKeys('invoice', 'post')),
    ];
    sort($expected, SORT_STRING);

    expect($stored)->toBe($expected)
        ->and(DB::table('permissions')->whereNotIn('guard_name', ['web', 'counter'])->count())->toBe(0);
});

it('plans a guard that two panels share once, with the keys of both panels', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));
    $tree->resource($tree->model('Models\\Invoice'), panel: 'counter');

    Filament::getPanel('counter')->authGuard('web');

    app(PermissionRegistry::class)->forget();

    expect(app(RowPlanner::class)->plan())->toEqual([
        new RowPlan('web', RowsState::Ready, null, due: finProtectorRowPlanKeys('invoice', 'post')),
    ]);
});

it('reads a registry of its own that asks no policy, and gives the rows the scoped registry would', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post);
    $tree->resource($order, panel: 'counter');

    // One policy where Laravel finds it by name, one elsewhere in the app that a provider registers.
    $byName = $tree->root.'Policies\\PostPolicy';
    $registered = $tree->root.'Rules\\OrderRules';

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($byName, finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class]));
    $tree->policy('Rules\\OrderRules', finProtectorPolicyCode($registered, finProtectorMethods(['viewAny' => 'order.viewAny']), [User::class]));

    Gate::policy($order, $registered);

    Permission::create(['name' => 'post.view', 'guard_name' => 'web']);

    $quiet = RowPlanner::withoutPolicies(app());
    $plans = $quiet->plan();

    expect($quiet->registry())->toBeInstanceOf(PermissionRegistry::class)
        ->and($quiet->registry())->not->toBe(app(PermissionRegistry::class))
        // A planner of its own each time, and nothing bound in its place.
        ->and(RowPlanner::withoutPolicies(app()))->not->toBe($quiet)
        ->and(RowPlanner::withoutPolicies(app())->registry())->not->toBe($quiet->registry())
        ->and(app(RowPlanner::class)->registry())->toBe(app(PermissionRegistry::class))
        // No policy was asked: PHP has neither class.
        ->and(class_exists($byName, false))->toBeFalse()
        ->and(class_exists($registered, false))->toBeFalse()
        ->and(array_map(fn ($entry): mixed => $entry->policy, $quiet->registry()->entities()))->toBe([null, null])
        ->and(array_map(fn (RowPlan $plan): array => [$plan->guard, count($plan->due), array_keys($plan->own)], $plans))->toBe([['web', 5, ['post.view']], ['counter', 6, []]]);

    // The container's planner reads the scoped registry, which asks both policies: the same rows in every field.
    expect(app(RowPlanner::class)->plan())->toEqual($plans)
        ->and(class_exists($byName, false))->toBeTrue()
        ->and(class_exists($registered, false))->toBeTrue();
});

it('plans a key with no panel on every panel\'s guard, as the editor offers it', function (): void {
    $tree = HostTree::make();

    config()->set('fin-protector.custom', ['reports.export' => ['label' => 'Export reports']]);

    $tree->resource($tree->model('Models\\Post'));

    $plans = app(RowPlanner::class)->plan();

    expect(array_map(fn (RowPlan $plan): array => [$plan->guard, $plan->due], $plans))->toBe([
        ['web', [...finProtectorRowPlanKeys('post'), 'reports.export']],
        ['counter', ['reports.export']],
    ])
        ->and(app(PermissionTree::class)->offered('counter'))->toBe(['reports.export']);
});

it('reads only: planning creates no row', function (): void {
    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    Permission::create(['name' => 'post.view', 'guard_name' => 'web']);

    $sent = [];

    DB::listen(function (QueryExecuted $query) use (&$sent): void {
        $sent[] = strtolower((string) strtok(ltrim($query->sql), ' '));
    });

    $plans = app(RowPlanner::class)->plan();

    expect($plans[0]->due)->toHaveCount(5)
        ->and($sent)->not->toBe([])
        ->and(array_values(array_unique($sent)))->toBe(['select'])
        ->and(finProtectorRowPlanStored())->toBe(['post.view@web']);
});

it('narrows the plan to the keys of the named models, and leaves pages, widgets and custom keys out of a named run', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    config()->set('fin-protector.custom', ['reports.export' => [], 'bad|key' => []]);

    $tree->resource($post, keys: ['view' => '123']);
    $tree->resource($post, panel: 'counter');
    $tree->resource($order);

    $ghost = $tree->resource($tree->root.'Models\\Ghost');

    Filament::getPanel('desk')->pages([AnnualSummary::class])->widgets([RevenueChart::class]);

    app(PermissionRegistry::class)->forget();

    $page = array_values(finProtectorEntry(AnnualSummary::class, 'desk')->keys);
    $widget = array_values(finProtectorEntry(RevenueChart::class, 'desk')->keys);
    $ghostKeys = array_values(finProtectorEntry($ghost, 'desk')->keys);
    sort($ghostKeys, SORT_STRING);

    $planner = app(RowPlanner::class);
    $all = $planner->plan();
    $withoutView = array_values(array_diff(finProtectorRowPlanKeys('post'), ['post.view']));

    // The page and the widget each have a key, and a run with no name plans them.
    expect($page)->toHaveCount(1)
        ->and($widget)->toHaveCount(1)
        ->and($ghostKeys)->toHaveCount(6)
        ->and($all[0]->due)->toContain($page[0], $widget[0], 'reports.export', 'order.view', 'post.viewAny', $ghostKeys[0])
        ->and($all[0]->refused)->toBe(['123' => ['digits', '123'], 'bad|key' => ['character', '|']])
        ->and($all[1]->due)->toBe([...$withoutView, 'reports.export'])
        ->and($all[1]->refused)->toBe(['123' => ['digits', '123'], 'bad|key' => ['character', '|']]);

    // The post is on both panels, and its resource pins view to a key of digits: the named run refuses that key and no other.
    expect($planner->plan([$post]))->toEqual([
        new RowPlan('web', RowsState::Ready, null, due: $withoutView, refused: ['123' => ['digits', '123']]),
        new RowPlan('counter', RowsState::Ready, null, due: $withoutView, refused: ['123' => ['digits', '123']]),
    ])
        // The order is on one panel: its guard's plan holds its keys, and the other guard's plan holds none.
        ->and($planner->plan([$order]))->toEqual([
            new RowPlan('web', RowsState::Ready, null, due: finProtectorRowPlanKeys('order')),
            new RowPlan('counter', RowsState::Ready, null),
        ])
        ->and(array_map(fn (RowPlan $plan): array => $plan->due, $planner->plan([$order, $post])))->toBe([
            [...finProtectorRowPlanKeys('order'), ...$withoutView],
            $withoutView,
        ])
        // A name is a class, whatever its case.
        ->and($planner->plan([strtoupper($order)]))->toEqual($planner->plan([$order]))
        // A resource whose model class does not exist is named by its own class, as the command names it.
        ->and($planner->plan([$ghost])[0]->due)->toBe($ghostKeys)
        // A page is no model: its name stands for no key.
        ->and(array_map(fn (RowPlan $plan): array => $plan->due, $planner->plan([AnnualSummary::class])))->toBe([[], []]);
});

it('refuses each key the editor draws disabled, with the reason', function (string $reason): void {
    [$refused, $offered] = finProtectorRowPlanHostRefusing($reason);

    $planner = app(RowPlanner::class);
    $plans = $planner->plan();

    expect($plans[0]->guard)->toBe('web')
        ->and($plans[0]->refused)->toBe($refused)
        ->and($plans[0]->due)->toBe($offered)
        // What the editor draws disabled under a name is what the plan refuses under that name.
        ->and(array_filter($plans[0]->refused, fn (int|string $key): bool => $key !== '', ARRAY_FILTER_USE_KEY))->toBe(app(PermissionTree::class)->disabled('web'));

    $applied = $planner->apply($plans);

    $stored = DB::table('permissions')->where('guard_name', 'web')->orderBy('name')->pluck('name')->all();
    sort($stored, SORT_STRING);

    // A refused key gets no row, and stays refused on the plan as it went.
    expect($stored)->toBe($offered)
        ->and($applied[0]->refused)->toBe($refused)
        ->and($applied[0]->created)->toBe($offered);
})->with(['empty', 'digits', 'character', 'length', 'case']);

it('tells a row stored in another spelling from a missing one, and never calls it there', function (): void {
    finProtectorRowPlanFoldsCase();

    $tree = HostTree::make();

    $tree->resource($tree->model('Models\\Post'));

    $own = Permission::create(['name' => 'post.viewAny', 'guard_name' => 'web']);

    Permission::create(['name' => 'Post.View', 'guard_name' => 'web']);

    $planner = app(RowPlanner::class);
    $plans = $planner->plan();
    $due = ['post.create', 'post.delete', 'post.deleteAny', 'post.update'];

    expect($plans[0]->own)->toBe(['post.viewAny' => $own->getKey()])
        ->and($plans[0]->twins)->toBe(['post.view' => 'Post.View'])
        ->and($plans[0]->due)->toBe($due);

    $applied = $planner->apply($plans);

    expect($applied[0]->created)->toBe($due)
        ->and($applied[0]->existed)->toBe([])
        ->and($applied[0]->twins)->toBe(['post.view' => 'Post.View'])
        ->and($applied[0]->failed)->toBeNull()
        // No second row was made for the twin, and its stored row keeps its spelling.
        ->and(finProtectorRowPlanStored())->toBe(['post.viewAny@web', 'Post.View@web', ...array_map(fn (string $key): string => $key.'@web', $due)]);

    // The next plan says the same of it.
    expect($planner->plan()[0]->twins)->toBe(['post.view' => 'Post.View'])
        ->and($planner->plan()[0]->due)->toBe([]);
});

it('carries the state of the database into every plan: no tables, no database', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    config()->set('fin-protector.custom', ['bad|key' => []]);

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');

    Schema::disableForeignKeyConstraints();

    foreach (['role_has_permissions', 'model_has_permissions', 'model_has_roles', 'permissions', 'roles'] as $table) {
        Schema::drop($table);
    }

    Schema::enableForeignKeyConstraints();

    $planner = app(RowPlanner::class);
    $plans = $planner->plan();

    // The state and nothing else: no key was looked for.
    expect($plans)->toEqual([
        new RowPlan('web', RowsState::NoTables, null),
        new RowPlan('counter', RowsState::NoTables, null),
    ])
        ->and($planner->apply($plans))->toEqual($plans);

    // A host's permission model on a connection whose database is not there. The path holds a line break, so the driver's message holds one too.
    config()->set('database.connections.gone', ['driver' => 'sqlite', 'database' => "/nonexistent/fin-protector\n    rows.sqlite", 'prefix' => '']);

    $elsewhere = new class extends Permission
    {
        protected $connection = 'gone';
    };

    app(PermissionRegistrar::class)->setPermissionClass($elsewhere::class);

    $sent = [];

    DB::listen(function (QueryExecuted $query) use (&$sent): void {
        $sent[] = $query->sql;
    });

    $plans = $planner->plan();

    expect(array_map(fn (RowPlan $plan): array => [$plan->guard, $plan->state, $plan->due, $plan->refused], $plans))->toBe([
        ['web', RowsState::NoDatabase, [], []],
        ['counter', RowsState::NoDatabase, [], []],
    ])
        ->and($plans[0]->reason)->toBeString()->not->toBe('')
        ->and($plans[0]->reason)->not->toContain("\n")
        ->and($plans[1]->reason)->toBe($plans[0]->reason)
        ->and($planner->apply($plans))->toEqual($plans)
        ->and($sent)->toBe([]);
});

it('writes every guard\'s rows in one transaction, and says for each key whether it was created or was there', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);
    $tree->resource($post, panel: 'counter');

    $view = Permission::create(['name' => 'post.view', 'guard_name' => 'web']);

    $planner = app(RowPlanner::class);
    $plans = $planner->plan();
    $onWeb = array_values(array_diff(finProtectorRowPlanKeys('post'), ['post.view']));

    expect($plans[0]->own)->toBe(['post.view' => $view->getKey()])
        ->and($plans[0]->due)->toBe($onWeb)
        ->and($plans[1]->due)->toBe(finProtectorRowPlanKeys('post'));

    // Another request creates one of the rows after the plan was made.
    DB::table('permissions')->insert(['name' => 'post.update', 'guard_name' => 'counter']);

    $commits = 0;

    Event::listen(TransactionCommitting::class, function () use (&$commits): void {
        $commits++;
    });

    $applied = $planner->apply($plans);

    expect($commits)->toBe(1)
        ->and(array_map(fn (RowPlan $plan): string => $plan->guard, $applied))->toBe(['web', 'counter'])
        ->and($applied[0]->created)->toBe($onWeb)
        ->and($applied[0]->existed)->toBe([])
        ->and($applied[1]->created)->toBe(array_values(array_diff(finProtectorRowPlanKeys('post'), ['post.update'])))
        ->and($applied[1]->existed)->toBe(['post.update'])
        ->and([$applied[0]->failed, $applied[1]->failed])->toBe([null, null])
        // The plan as it was made is carried along.
        ->and($applied[0]->due)->toBe($onWeb)
        ->and($applied[0]->own)->toBe(['post.view' => $view->getKey()])
        ->and(DB::table('permissions')->where('guard_name', 'web')->count())->toBe(6)
        ->and(DB::table('permissions')->where('guard_name', 'counter')->count())->toBe(6);

    // Nothing is due now: no statement is sent, and nothing is said to have been created.
    $again = $planner->plan();
    $sent = [];

    DB::listen(function (QueryExecuted $query) use (&$sent): void {
        $sent[] = $query->sql;
    });

    $applied = $planner->apply($again);

    expect(array_map(fn (RowPlan $plan): array => [$plan->due, $plan->created, $plan->existed, $plan->failed], $applied))->toBe([[[], [], [], null], [[], [], [], null]])
        ->and($sent)->toBe([])
        ->and($commits)->toBe(1);
});

it('turns a write the database or the host refuses into failed on every plan, with the reason on one line, and leaves no row of the run', function (): void {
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

    $planner = app(RowPlanner::class);
    $applied = $planner->apply($planner->plan());

    expect(array_map(fn (RowPlan $plan): array => [$plan->guard, $plan->failed, $plan->created, $plan->existed], $applied))->toBe([
        ['web', 'refused by the host', null, null],
        ['counter', 'refused by the host', null, null],
    ])
        // The first guard's rows went with the second's.
        ->and(finProtectorRowPlanStored())->toBe(['post.view@web']);
});

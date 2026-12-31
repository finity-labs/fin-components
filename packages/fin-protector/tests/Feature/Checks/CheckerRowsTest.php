<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Generator\RowPlan;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Roles\PermissionRows;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * What the permission rows show, as findings of the check: a key with no
 * row, a row in another spelling, a row nothing declares, a key no role
 * holds, and what is left where the rows cannot be read.
 *
 * Where two databases read the same rows in two ways, the test asks its own
 * database whether the two names are one row.
 */

/**
 * The errors and warnings the real plans give, row plans among them.
 *
 * @return list<CheckFinding>
 */
function finProtectorRowFound(): array
{
    $plans = app(PolicyPlanner::class)->plan();

    return app(Checker::class)->found($plans, app(RegistrationPlanner::class)->plan($plans), app(RowPlanner::class)->plan(null));
}

/**
 * The findings of one type.
 *
 * @param  list<CheckFinding>|null  $found  the whole check's where none is given
 *
 * @return list<CheckFinding>
 */
function finProtectorRowOf(CheckType $type, ?array $found = null): array
{
    return array_values(array_filter($found ?? app(Checker::class)->result()->findings, static fn (CheckFinding $finding): bool => $finding->type === $type));
}

/**
 * A tree with one model whose policy is whole, on the panels given, so only
 * the rows leave something to find. Returns the resource's keys.
 *
 * @param  list<string>  $panels
 *
 * @return array<string, string>
 */
function finProtectorRowHost(array $panels = ['desk']): array
{
    $tree = HostTree::make();
    $model = $tree->model('Models\\Invoice');
    $resource = '';

    foreach ($panels as $panel) {
        $resource = $tree->resource($model, only: ['viewAny', 'view'], panel: $panel);
    }

    $keys = finProtectorKeysOf($tree, $resource);
    $tree->policy('Policies\\InvoicePolicy', finProtectorPolicyCode($tree->root.'Policies\\InvoicePolicy', finProtectorMethods($keys), [User::class]));
    finProtectorNewProcess($tree);

    return $keys;
}

/**
 * A row stored by hand, held by as many roles as said.
 */
function finProtectorRowStored(string $name, string $guard = 'web', int $roles = 0): void
{
    $permission = app(PermissionRegistrar::class)->getPermissionClass()::query()->create(['name' => $name, 'guard_name' => $guard]);

    for ($number = 1; $number <= $roles; $number++) {
        app(PermissionRegistrar::class)->getRoleClass()::query()->create(['name' => "{$name} {$number}", 'guard_name' => $guard])->permissions()->attach($permission->getKey());
    }
}

/**
 * Spatie's five tables are gone, as before the host migrated.
 */
function finProtectorRowDropsTheTables(): void
{
    Schema::disableForeignKeyConstraints();

    foreach (['role_has_permissions', 'model_has_permissions', 'model_has_roles', 'permissions', 'roles'] as $table) {
        Schema::drop($table);
    }

    Schema::enableForeignKeyConstraints();
}

it('warns of a key with no row, once per key and guard, with the command that creates the rows', function (): void {
    $keys = finProtectorRowHost(['desk', 'counter']);
    finProtectorRowsInPlace();
    DB::table('permissions')->where('name', $keys['view'])->delete();
    DB::table('permissions')->where('name', $keys['viewAny'])->where('guard_name', 'web')->delete();

    $found = finProtectorRowOf(CheckType::NoRow, finProtectorRowFound());

    expect(array_map(static fn (CheckFinding $finding): array => [$finding->subject, $finding->guard, $finding->text], $found))->toEqualCanonicalizing([
        [$keys['view'], 'web', 'no row on web'],
        [$keys['viewAny'], 'web', 'no row on web'],
        [$keys['view'], 'counter', 'no row on counter'],
    ])
        ->and(array_unique(array_column($found, 'wayOut')))->toBe(['php artisan fin-protector:generate --rows'])
        ->and($found[0]->level())->toBe(CheckLevel::Warning)
        // A key with no row is held by no role, and that is not said beside it.
        ->and(array_map(static fn (CheckFinding $finding): array => [$finding->subject, $finding->guard], finProtectorRowOf(CheckType::UnheldKey)))->toBe([[$keys['viewAny'], 'counter']]);
});

it('reads a row in capitals as the database does: the key\'s row in another spelling, or no row and one nothing declares', function (): void {
    $keys = finProtectorRowHost();
    $stored = strtoupper($keys['view']);
    finProtectorRowsInPlace();
    DB::table('permissions')->where('name', $keys['view'])->delete();
    finProtectorRowStored($stored);

    $found = array_values(array_filter(finProtectorRowFound(), static fn (CheckFinding $finding): bool => $finding->subject === $keys['view']));

    expect($found)->toHaveCount(1)
        ->and($found[0]->level())->toBe(CheckLevel::Warning)
        ->and($found[0]->guard)->toBe('web');

    if (app(PermissionRows::class)->sameRow($keys['view'], 'web') !== null) {
        expect($found[0]->type)->toBe(CheckType::RowInAnotherSpelling)
            ->and($found[0]->text)->toBe("its row on web is stored as {$stored}, so a check for {$keys['view']} finds no row")
            ->and($found[0]->wayOut)->toBe("pin {$stored} with key: or keys:, or correct the row's name in the database")
            ->and(finProtectorRowOf(CheckType::UndeclaredRow))->toBe([]);
    } else {
        expect($found[0]->type)->toBe(CheckType::NoRow)
            ->and(array_column(finProtectorRowOf(CheckType::UndeclaredRow), 'subject'))->toBe([$stored]);
    }
});

it('reads a row in another spelling on a column that takes the two for one name, on every database', function (): void {
    $keys = finProtectorRowHost();

    if (DB::getDriverName() === 'sqlite') {
        // A column of its own stands in for a server's collation.
        DB::statement('PRAGMA foreign_keys = OFF');
        DB::statement('DROP TABLE permissions');
        DB::statement('CREATE TABLE permissions (id integer primary key autoincrement, name varchar collate nocase not null, guard_name varchar not null, created_at datetime, updated_at datetime, unique(name, guard_name))');
    }

    finProtectorRowsInPlace();
    DB::table('permissions')->where('name', $keys['view'])->delete();
    finProtectorRowStored(strtoupper($keys['view']));

    expect(app(PermissionRows::class)->sameRow($keys['view'], 'web'))->not->toBeNull();

    $result = app(Checker::class)->result()->findings;

    expect(array_map(static fn (CheckFinding $finding): array => [$finding->type->value, $finding->subject], $result))->toBe([
        ['row-in-another-spelling', $keys['view']],
        // The test base's two panels ask for no access permission, and each has a note.
        ['panel-open', 'counter'],
        ['panel-open', 'desk'],
        ['unheld-key', $keys['viewAny']],
    ])
        ->and($result[0]->text)->toContain(strtoupper($keys['view']))
        ->and($result[0]->wayOut)->toContain('key:')->toContain('keys:')->toContain('database');
});

it('leaves a key that can have no row to the one warning about the key', function (): void {
    finProtectorRowHost();
    config()->set('fin-protector.custom', ['ledger|close' => []]);
    FinProtector::forget();
    finProtectorRowsInPlace();

    $about = array_filter(finProtectorRowFound(), static fn (CheckFinding $finding): bool => $finding->subject === 'ledger|close');

    expect(array_values(array_map(static fn (CheckFinding $finding): string => $finding->type->value, $about)))->toBe(['unsafe-key'])
        ->and(array_values(array_filter(app(Checker::class)->result()->findings, static fn (CheckFinding $finding): bool => $finding->subject === 'ledger|close')))->toEqual(array_values($about));
});

it('notes a row nothing declares with how many roles hold it, and says nothing of a guard no panel uses', function (): void {
    finProtectorRowHost();
    finProtectorRowsInPlace();
    finProtectorRowStored('export-reports', roles: 2);
    finProtectorRowStored('import-reports', roles: 1);
    finProtectorRowStored('old-reports');
    finProtectorRowStored('api-only', 'api', roles: 1);

    $notes = finProtectorRowOf(CheckType::UndeclaredRow);

    expect(array_map(static fn (CheckFinding $note): array => [$note->subject, $note->guard, $note->text, $note->roles], $notes))->toBe([
        ['export-reports', 'web', 'declared by nothing; 2 roles', 2],
        ['import-reports', 'web', 'declared by nothing; 1 role', 1],
        ['old-reports', 'web', 'declared by nothing; 0 roles', 0],
    ])
        ->and($notes[0]->level())->toBe(CheckLevel::Note)
        ->and($notes[0]->wayOut)->toBe('list the key under custom in config/fin-protector.php to declare it')
        ->and(app(Checker::class)->result()->exitCode(true))->toBe(0);
});

it('notes a key no role holds, and none that one holds', function (): void {
    $keys = finProtectorRowHost();
    finProtectorRowsInPlace();
    app(PermissionRegistrar::class)->getRoleClass()::query()->create(['name' => 'editor', 'guard_name' => 'web'])
        ->permissions()->attach(DB::table('permissions')->where('name', $keys['view'])->value('id'));

    $notes = finProtectorRowOf(CheckType::UnheldKey);

    expect($notes)->toHaveCount(1)
        ->and([$notes[0]->subject, $notes[0]->guard, $notes[0]->text, $notes[0]->roles, $notes[0]->wayOut])->toBe([$keys['viewAny'], 'web', 'no role holds it', 0, '']);
});

it('names the rows as the one skipped part where the tables are missing, and still finds what the code shows', function (bool $openModel): void {
    if ($openModel) {
        $tree = HostTree::make();
        $tree->resource($tree->model('Models\\Post'));
    } else {
        finProtectorRowHost(['desk', 'counter']);
    }

    finProtectorRowDropsTheTables();
    FinProtector::forget();

    $result = app(Checker::class)->result();

    expect($result->skipped)->toBe([['part' => 'rows', 'reason' => 'the permission tables are missing']])
        ->and(app(RowPlanner::class)->plan(null))->toHaveCount(2)
        ->and($result->skipped[0]['reason'])->toBe(app(PlanLines::class)->whyNoRows(app(RowPlanner::class)->plan(null)[0]))
        ->and(array_filter($result->findings, static fn (CheckFinding $finding): bool => $finding->type->needsRows()))->toBe([])
        // What takes no table to know is still said: the note on each of the test base's two panels, which ask for no access permission.
        ->and(array_map(static fn (CheckFinding $finding): CheckType => $finding->type, $result->findings))->toBe([...($openModel ? [CheckType::NoPolicy] : []), CheckType::PanelOpen, CheckType::PanelOpen])
        ->and($result->isEmpty())->toBeFalse()
        ->and([$result->exitCode(false), $result->exitCode(true)])->toBe($openModel ? [1, 1] : [0, 1]);
})->with(['a model with no policy' => [true], 'nothing else to find' => [false]]);

it('finds nothing in a row plan whose rows were not looked at, whatever the plan holds', function (RowsState $state): void {
    $keys = finProtectorRowHost();
    $plans = app(PolicyPlanner::class)->plan();
    $registration = app(RegistrationPlanner::class)->plan($plans);
    $plan = new RowPlan('web', $state, due: [$keys['view']], twins: [$keys['viewAny'] => strtoupper($keys['viewAny'])]);

    expect(app(Checker::class)->found($plans, $registration, [$plan]))->toHaveCount($state === RowsState::Ready ? 2 : 0);
})->with(RowsState::cases());

it('names the rows as skipped where no database answers, with the driver\'s message on one line', function (): void {
    finProtectorRowHost();
    config()->set('database.connections.gone', ['driver' => 'sqlite', 'database' => "/nonexistent/fin-protector\n    rows.sqlite", 'prefix' => '']);

    $elsewhere = new class extends Permission
    {
        protected $connection = 'gone';
    };

    app(PermissionRegistrar::class)->setPermissionClass($elsewhere::class);

    $result = app(Checker::class)->result();

    // Nothing but the note on each of the test base's two panels, which takes no database to know.
    expect(array_map(static fn (CheckFinding $finding): array => [$finding->type->value, $finding->subject], $result->findings))->toBe([['panel-open', 'counter'], ['panel-open', 'desk']])
        ->and($result->skipped)->toHaveCount(1)
        ->and($result->skipped[0]['part'])->toBe('rows')
        ->and($result->skipped[0]['reason'])->toContain('/nonexistent/fin-protector rows.sqlite')->not->toContain("\n");
});

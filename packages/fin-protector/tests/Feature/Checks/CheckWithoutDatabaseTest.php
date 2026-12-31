<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Roles\PermissionRows;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The check where the permission rows cannot be read: before the host
 * migrated, in a CI job with no database, and where the permission table is
 * there and the tables of the roles are not. What the code shows is
 * reported all the same, one line says that the row checks did not run,
 * and only a strict run fails for it.
 */
beforeEach(function (): void {
    Process::fake();
});

/** The three states: the word a data set hands over. */
const FIN_PROTECTOR_CHECK_NO_DB_STATES = ['no tables' => ['tables'], 'no database' => ['database'], 'no role tables' => ['roles']];

/**
 * Takes the rows away, and gives the reason a run names for it.
 */
function finProtectorCheckNoDbLoses(string $what): string
{
    if ($what === 'roles') {
        return finProtectorCheckNoDbLosesTheRoles();
    }

    if ($what === 'tables') {
        Schema::disableForeignKeyConstraints();

        foreach (['role_has_permissions', 'model_has_permissions', 'model_has_roles', 'permissions', 'roles'] as $table) {
            Schema::drop($table);
        }

        Schema::enableForeignKeyConstraints();
    } else {
        config()->set('database.connections.gone', ['driver' => 'sqlite', 'database' => '/nonexistent/fin-protector-check.sqlite', 'prefix' => '']);

        $elsewhere = new class extends Permission
        {
            protected $connection = 'gone';
        };

        app(PermissionRegistrar::class)->setPermissionClass($elsewhere::class);
    }

    $reason = app(PlanLines::class)->whyNoRows(app(RowPlanner::class)->plan(null)[0]);

    expect($reason)->toContain($what === 'tables' ? 'the permission tables are missing' : '/nonexistent/fin-protector-check.sqlite');

    return (string) $reason;
}

/**
 * Takes the tables of the roles away and leaves the permission table, and
 * gives the reason a run names for it: the database's own message on the
 * first guard's rows.
 */
function finProtectorCheckNoDbLosesTheRoles(): string
{
    foreach (['role_has_permissions', 'model_has_roles', 'roles'] as $table) {
        Schema::drop($table);
    }

    expect(app(PermissionRows::class)->state())->toBe([RowsState::Ready, null]);

    try {
        app(PermissionRows::class)->all('web');
    } catch (QueryException $thrown) {
        return 'the roles could not be read: '.rtrim((string) preg_replace('/\s+/', ' ', $thrown->getMessage()), '.');
    }

    throw new LogicException('The rows were read with their roles.');
}

/**
 * Rows with something to find of each kind on the guard web: a key with no
 * row, a key whose row is stored in capitals, a row nothing declares and a
 * key no role holds.
 */
function finProtectorCheckNoDbRows(): void
{
    finProtectorRowsInPlace();

    [$first, $second] = DB::table('permissions')->where('guard_name', 'web')->orderBy('id')->pluck('name')->all();

    DB::table('permissions')->where('guard_name', 'web')->where('name', $first)->delete();
    DB::table('permissions')->where('guard_name', 'web')->where('name', $second)->update(['name' => strtoupper($second)]);
    DB::table('permissions')->insert(['name' => 'legacy.export', 'guard_name' => 'web']);
}

/**
 * A host whose two panels each carry the resource of a model with a whole
 * policy, and whose access permission is in force, so the check has
 * nothing to say of them. With $wrong it has one error and one warning of the code's own as
 * well: a model with no policy, and a config entry that matches nothing.
 *
 * @return string the model with no policy
 */
function finProtectorCheckNoDbHost(bool $wrong = false): string
{
    finProtectorPanelsInForce();

    $tree = HostTree::make();
    $invoice = $tree->model('Models\\Invoice');
    $tag = $tree->model('Models\\Tag');
    $resource = $tree->resource($invoice, only: ['viewAny', 'view']);
    $tree->resource($invoice, only: ['viewAny', 'view'], panel: 'counter');
    $keys = finProtectorKeysOf($tree, $resource);

    $tree->policy('Policies\\InvoicePolicy', finProtectorPolicyCode($tree->root.'Policies\\InvoicePolicy', finProtectorMethods($keys), [User::class]));

    if ($wrong) {
        $tree->resource($tag, only: ['viewAny']);
        config()->set('fin-protector.exclude', ['App\\Filament\\OldPage']);
    }

    finProtectorNewProcess($tree);

    return $tag;
}

it('names the row checks as skipped where nothing else is wrong, and fails only a strict run', function (string $what): void {
    finProtectorCheckNoDbHost();
    $reason = finProtectorCheckNoDbLoses($what);

    // One part and one line, though two guards could not be read.
    expect(app(RowPlanner::class)->plan(null))->toHaveCount(2);

    foreach ([[[], 0], [['-v' => true], 0], [['--strict' => true], 1]] as [$parameters, $code]) {
        [$exit, $lines] = finProtectorCheck($parameters);

        expect($exit)->toBe($code)
            ->and($lines)->toBe([
                "Skipped rows {$reason}: the row checks did not run",
                '0 errors, 0 warnings, 0 notes. Row checks skipped.',
            ]);
    }
})->with(FIN_PROTECTOR_CHECK_NO_DB_STATES);

it('still finds what the code shows, and nothing that only the rows could show', function (string $what): void {
    $open = finProtectorCheckNoDbHost(wrong: true);
    $reason = finProtectorCheckNoDbLoses($what);
    $rowWords = ['no row', 'no role holds', 'declared by nothing', 'nothing declares', 'is stored as'];

    foreach ([[], ['-v' => true]] as $parameters) {
        [$exit, $lines] = finProtectorCheck($parameters);

        expect($exit)->toBe(1)
            ->and($lines)->toHaveCount(4)
            ->and($lines[0])->toStartWith("Error {$open} no policy")
            ->and($lines[1])->toStartWith('Warning App\\Filament\\OldPage the entry under exclude')
            ->and($lines[2])->toBe("Skipped rows {$reason}: the row checks did not run")
            ->and($lines[3])->toBe('1 error, 1 warning, 0 notes. Row checks skipped.')
            ->and(array_filter($lines, static fn (string $line): bool => array_filter($rowWords, static fn (string $words): bool => str_contains($line, $words)) !== []))->toBe([]);
    }
})->with(FIN_PROTECTOR_CHECK_NO_DB_STATES);

it('does not call an accept entry stale that only the rows could settle, and still warns of one the code settles', function (string $what): void {
    finProtectorCheckNoDbHost();
    finProtectorCheckNoDbLoses($what);
    config()->set('fin-protector.check.accept', [
        CheckType::NoRow->value => ['some.key'],
        CheckType::RowInAnotherSpelling->value => ['another.key'],
        CheckType::NoPolicy->value => ['App\\Models\\Gone'],
    ]);

    [$exit, $lines] = finProtectorCheck();

    expect($exit)->toBe(0)
        ->and($lines)->toHaveCount(3)
        ->and($lines[0])->toStartWith('Warning no-policy: App\\Models\\Gone names nothing that was found')
        ->and($lines[1])->toStartWith('Skipped rows ')
        ->and($lines[2])->toBe('0 errors, 1 warning, 0 notes. Row checks skipped.');
})->with(FIN_PROTECTOR_CHECK_NO_DB_STATES);

it('writes nothing and starts no process where the rows cannot be read', function (string $what): void {
    finProtectorCheckNoDbHost(wrong: true);
    finProtectorCheckNoDbLoses($what);
    $statements = [];

    DB::listen(static function ($query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    $exits = array_map(static fn (array $parameters): int => finProtectorCheck($parameters)[0], [[], ['-v' => true], ['--strict' => true]]);

    expect($exits)->toBe([1, 1, 1])
        ->and(array_values(array_filter($statements, static fn (string $sql): bool => preg_match('/^\s*(select|pragma|show|explain)\b/i', $sql) !== 1)))->toBe([]);

    Process::assertNothingRan();
})->with(FIN_PROTECTOR_CHECK_NO_DB_STATES);

it('leaves out every finding about a row where the roles are gone, though the permission table has them', function (): void {
    $open = finProtectorCheckNoDbHost(wrong: true);
    finProtectorCheckNoDbRows();

    $before = array_column(app(Checker::class)->result()->findings, 'type');

    expect($before)->toContain(CheckType::NoRow)
        ->toContain(CheckType::UndeclaredRow)
        ->toContain(CheckType::UnheldKey);

    $reason = finProtectorCheckNoDbLosesTheRoles();

    foreach ([[], ['-v' => true], ['--strict' => true]] as $parameters) {
        [$exit, $lines] = finProtectorCheck($parameters);

        expect($exit)->toBe(1)
            ->and($lines)->toHaveCount(4)
            ->and($lines[0])->toStartWith("Error {$open} no policy")
            ->and($lines[1])->toStartWith('Warning App\\Filament\\OldPage the entry under exclude')
            ->and($lines[2])->toBe("Skipped rows {$reason}: the row checks did not run")
            ->and($lines[3])->toBe('1 error, 1 warning, 0 notes. Row checks skipped.');
    }
});

it('says it in --json as one skipped part with the reason, and ends with the code of the plain run', function (): void {
    finProtectorCheckNoDbHost();
    finProtectorCheckNoDbRows();
    $reason = finProtectorCheckNoDbLosesTheRoles();

    foreach ([[['--json' => true], 0], [['--json' => true, '--strict' => true], 1]] as [$parameters, $code]) {
        [$exit, , $printed] = finProtectorCheck($parameters);

        expect($exit)->toBe($code)
            ->and(json_decode($printed, true, flags: JSON_THROW_ON_ERROR))->toBe([
                'version' => 1,
                'errors' => 0,
                'warnings' => 0,
                'notes' => 0,
                'accepted' => 0,
                'skipped' => [['part' => 'rows', 'reason' => $reason]],
                'findings' => [],
            ]);
    }
});

it('skips nothing for an error that is not the database\'s', function (): void {
    finProtectorCheckNoDbHost();
    finProtectorCheckNoDbRows();

    $broken = new class extends Permission
    {
        protected $table = 'permissions';

        public function roles(): BelongsToMany
        {
            throw new LogicException('not the database');
        }
    };

    app(PermissionRegistrar::class)->setPermissionClass($broken::class);

    expect(static fn (): array => finProtectorCheck())->toThrow(LogicException::class, 'not the database');
});

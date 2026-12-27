<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\CheckResult;
use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Tests\Fixtures\Checks\EveryFinding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * The whole check on one host that holds every kind of finding one tree can
 * hold: what it finds, that it reads everything once, and that it only
 * reads.
 */

/**
 * The statements that are sent while the callback runs.
 *
 * @return list<string>
 */
function finProtectorOnceStatements(Closure $while): array
{
    $statements = [];
    $listening = true;

    DB::listen(static function ($query) use (&$statements, &$listening): void {
        if ($listening) {
            $statements[] = $query->sql;
        }
    });

    $while();
    $listening = false;

    return $statements;
}

it('finds exactly what the host holds, in print order, and counts its notes by kind', function (): void {
    $host = EveryFinding::make();

    $result = app(Checker::class)->result();
    $notes = array_filter($result->findings, static fn (CheckFinding $finding): bool => $finding->level() === CheckLevel::Note);
    $found = array_map(
        static fn (CheckFinding $finding): array => ['type' => $finding->type, 'subject' => $finding->subject, 'guard' => $finding->guard],
        array_slice($result->findings, 0, count($result->findings) - count($notes)),
    );
    $kinds = array_count_values(array_map(static fn (CheckFinding $note): string => $note->type->value, $notes));
    ksort($kinds);

    expect($result)->toBeInstanceOf(CheckResult::class)
        ->and($found)->toBe($host->expected())
        ->and($kinds)->toEqual($host->expectedNotes())
        ->and([$result->errors(), $result->warnings(), $result->notes(), $result->accepted()])->toBe([7, 6, 4, 0])
        ->and($result->skipped)->toBe([])
        ->and($result->findings)->toBe(CheckResult::inOrder($result->findings));
});

it('says of each finding on that host what the host was given it for', function (): void {
    $host = EveryFinding::make();
    $names = $host->names;
    $findings = app(Checker::class)->result()->findings;
    $of = static fn (CheckType $type): array => array_values(array_filter($findings, static fn (CheckFinding $finding): bool => $finding->type === $type));
    $rules = $of(CheckType::CustomRule);

    expect($of(CheckType::StaleKey)[0]->wayOut)->toBe("change view_any_page to {$names['pageViewAny']} in {$names['pagePolicyFile']}")
        ->and($of(CheckType::PolicyClassGone)[0]->file)->toBe($names['provider'])
        ->and($of(CheckType::PolicyNotInForce)[0]->file)->toBe($names['clipPolicyFile'])
        ->and(array_column($rules, 'subject'))->toBe(array_map(static fn (string $method): string => $names['pagePolicy'].'::'.$method, ['before', 'create', 'delete', 'view']))
        ->and(array_column($of(CheckType::UnusedPolicyFile), 'subject'))->toBe([$names['orphanPolicyFile'], $names['audioPolicyFile']])
        ->and($of(CheckType::UnusedPolicyFile)[0]->text)->toBe('in force for no model')
        ->and($of(CheckType::UnusedPolicyFile)[0]->file)->toBe($names['orphanPolicyFile'])
        ->and(array_column($of(CheckType::UndeclaredRow), 'roles', 'subject'))->toMatchArray([$names['heldRow'] => 1, $names['loneRow'] => 0])
        ->and(array_column($findings, 'subject'))->not->toContain($names['elsewhereRow'])
        // One line each, with no full stop, and every error and warning has a way out.
        ->and(array_filter($findings, static fn (CheckFinding $finding): bool => preg_match('/\R|\.$/', $finding->text.$finding->wayOut) === 1))->toBe([])
        ->and(array_filter($findings, static fn (CheckFinding $finding): bool => $finding->level() !== CheckLevel::Note && $finding->wayOut === ''))->toBe([]);
});

it('reads everything once: the row planner\'s statements, and one more for each guard', function (): void {
    EveryFinding::make();

    $planner = finProtectorOnceStatements(static fn () => app(RowPlanner::class)->plan(null));
    FinProtector::forget();
    $check = finProtectorOnceStatements(static fn () => app(Checker::class)->result());

    expect($planner)->not->toBe([])
        ->and($check)->toHaveCount(count($planner) + 2);
});

it('sends selects only, starts no process, and changes no file and no row', function (): void {
    $host = EveryFinding::make();
    Process::fake();
    $counts = static fn (): array => array_map(static fn (string $table): int => DB::table($table)->count(), ['permissions', 'roles', 'role_has_permissions']);
    $rows = $counts();
    $hash = $host->tree->hash();

    $statements = finProtectorOnceStatements(static fn () => app(Checker::class)->result());

    expect(array_filter($statements, static fn (string $sql): bool => preg_match('/^\s*\(?\s*(select|pragma|show|explain)\b/i', $sql) !== 1))->toBe([])
        ->and($host->tree->hash())->toBe($hash)
        ->and($counts())->toBe($rows);

    Process::assertNothingRan();
});

it('hands the errors and warnings of given plans over with no note, and sends no statement for them', function (): void {
    $host = EveryFinding::make();
    $plans = app(PolicyPlanner::class)->plan();
    $registration = app(RegistrationPlanner::class)->plan($plans);
    $rows = app(RowPlanner::class)->plan(null);
    $found = [];

    $statements = finProtectorOnceStatements(static function () use (&$found, $plans, $registration, $rows): void {
        $found = app(Checker::class)->found($plans, $registration, $rows);
    });

    expect($statements)->toBe([])
        ->and(array_map(
            static fn (CheckFinding $finding): array => ['type' => $finding->type, 'subject' => $finding->subject, 'guard' => $finding->guard],
            CheckResult::inOrder($found),
        ))->toBe($host->expected());
});

<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\CheckResult;
use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Enums\FindingType;

/**
 * The one table of finding types, a finding, and what a result makes of its
 * findings. The names are written out here and not computed: a host's config
 * and a CI job's reading of the JSON carry them, so a changed name is a break.
 */

/**
 * Every type's name with its level, in the table's order.
 *
 * @return array<string, string>
 */
function finProtectorCheckTypes(): array
{
    return [
        'same-key' => 'error',
        'case-only' => 'error',
        'ability-name' => 'error',
        'no-policy' => 'error',
        'no-method' => 'error',
        'policy-method-not-public' => 'error',
        'policy-not-in-force' => 'error',
        'policy-class-gone' => 'error',
        'policy-not-made' => 'error',
        'unknown-argument' => 'warning',
        'repeated-attribute' => 'warning',
        'unreadable-attribute' => 'warning',
        'method-not-callable' => 'warning',
        'method-failed' => 'warning',
        'invalid-value' => 'warning',
        'unknown-ability' => 'warning',
        'ineffective-field' => 'warning',
        'misplaced-declaration' => 'warning',
        'model-not-found' => 'warning',
        'class-failed' => 'warning',
        'plugin-failed' => 'warning',
        'unmatched-config-entry' => 'warning',
        'unsafe-key' => 'warning',
        'resolver-failed' => 'warning',
        'stale-key' => 'warning',
        'answers-yes' => 'warning',
        'no-row' => 'warning',
        'row-in-another-spelling' => 'warning',
        'call-outranked' => 'warning',
        'not-checked' => 'warning',
        'no-super-admin-role' => 'warning',
        'no-super-admin' => 'warning',
        'super-admin-with-teams' => 'warning',
        'not-enforced' => 'warning',
        'trait-not-called' => 'warning',
        'misplaced-trait' => 'warning',
        'no-box' => 'warning',
        'open-in-cluster' => 'warning',
        'panel-unheld' => 'warning',
        'users-refused' => 'warning',
        'no-filament-user' => 'warning',
        'user-model-not-read' => 'warning',
        'panel-closed' => 'warning',
        'unmatched-accept-entry' => 'warning',
        'invalid-accept-entry' => 'warning',
        'custom-rule' => 'note',
        'own-check' => 'note',
        'undeclared-row' => 'note',
        'unheld-key' => 'note',
        'unused-policy-file' => 'note',
        'panel-open' => 'note',
    ];
}

function finProtectorCheckFinding(CheckType $type, string $subject = 'Subject', bool $accepted = false, ?string $guard = null): CheckFinding
{
    return new CheckFinding($type, $subject, 'what is wrong', guard: $guard, accepted: $accepted);
}

it('has the fifty-one types under these names, in this order', function (): void {
    expect(array_map(static fn (CheckType $type): string => $type->value, CheckType::cases()))->toBe(array_keys(finProtectorCheckTypes()))
        ->and(CheckType::cases())->toHaveCount(51);
});

it('gives :dataset its level', function (string $name, string $level): void {
    expect(CheckType::from($name)->level()->value)->toBe($level);
})->with(array_map(
    static fn (string $name, string $level): array => [$name, $level],
    array_keys(finProtectorCheckTypes()),
    array_values(finProtectorCheckTypes()),
));

it('has a warning of the same name for every declaration mistake, and an error for every collision', function (): void {
    foreach (FindingType::cases() as $mistake) {
        $type = CheckType::fromFinding($mistake);

        expect($type->value)->toBe($mistake->value)
            ->and($type->level())->toBe(CheckLevel::Warning);
    }

    foreach (CollisionType::cases() as $collision) {
        $type = CheckType::fromCollision($collision);

        expect($type->value)->toBe($collision->value)
            ->and($type->level())->toBe(CheckLevel::Error);
    }
});

it('lets every error and warning be accepted but the two about the accept list, and no note', function (): void {
    $not = array_filter(CheckType::cases(), static fn (CheckType $type): bool => ! $type->canBeAccepted());

    expect(array_values($not))->toBe([
        CheckType::UnmatchedAcceptEntry,
        CheckType::InvalidAcceptEntry,
        CheckType::CustomRule,
        CheckType::OwnCheck,
        CheckType::UndeclaredRow,
        CheckType::UnheldKey,
        CheckType::UnusedPolicyFile,
        CheckType::PanelOpen,
    ]);
});

it('says of eight types that only a reading of the rows can find them', function (): void {
    $rows = array_filter(CheckType::cases(), static fn (CheckType $type): bool => $type->needsRows());

    expect(array_values($rows))->toBe([
        CheckType::NoRow,
        CheckType::RowInAnotherSpelling,
        CheckType::NoSuperAdminRole,
        CheckType::NoSuperAdmin,
        CheckType::PanelUnheld,
        CheckType::UsersRefused,
        CheckType::UndeclaredRow,
        CheckType::UnheldKey,
    ]);
});

it('has three levels, each with the word a line starts with', function (): void {
    expect(array_map(static fn (CheckLevel $level): array => [$level->value, $level->word()], CheckLevel::cases()))->toBe([
        ['error', 'Error'],
        ['warning', 'Warning'],
        ['note', 'Note'],
    ]);
});

it('makes a finding of a type, a subject and a text, with nothing else set', function (): void {
    $finding = new CheckFinding(CheckType::NoPolicy, 'App\\Models\\Tag', 'no policy');

    expect(get_object_vars($finding))->toBe([
        'type' => CheckType::NoPolicy,
        'subject' => 'App\\Models\\Tag',
        'text' => 'no policy',
        'wayOut' => '',
        'file' => null,
        'guard' => null,
        'model' => null,
        'method' => null,
        'roles' => null,
        'accepted' => false,
        'count' => null,
    ])
        ->and($finding->level())->toBe(CheckLevel::Error)
        ->and(finProtectorCheckFinding(CheckType::NoRow)->level())->toBe(CheckLevel::Warning)
        ->and(finProtectorCheckFinding(CheckType::UnheldKey)->level())->toBe(CheckLevel::Note);
});

it('copies a finding with the named fields changed, and leaves the first as it was', function (): void {
    $finding = new CheckFinding(CheckType::UndeclaredRow, 'post.view', 'declared by nothing', 'a way out', 'app/Post.php', 'web', 'App\\Models\\Post', 'view', 2);
    $accepted = $finding->with(accepted: true);

    expect($accepted)->not->toBe($finding)
        ->and($accepted->accepted)->toBeTrue()
        ->and($finding->accepted)->toBeFalse()
        ->and(array_diff_key(get_object_vars($accepted), ['accepted' => true]))->toBe(array_diff_key(get_object_vars($finding), ['accepted' => true]));
});

it('counts the errors and warnings that are not accepted, the accepted ones, and the kinds of note', function (): void {
    $result = new CheckResult([
        finProtectorCheckFinding(CheckType::NoPolicy, 'a'),
        finProtectorCheckFinding(CheckType::NoPolicy, 'b', accepted: true),
        finProtectorCheckFinding(CheckType::NoRow, 'c'),
        finProtectorCheckFinding(CheckType::NoRow, 'd'),
        finProtectorCheckFinding(CheckType::StaleKey, 'e', accepted: true),
        ...array_map(static fn (int $n): CheckFinding => finProtectorCheckFinding(CheckType::UndeclaredRow, 'row.'.$n), range(1, 7)),
        ...array_map(static fn (int $n): CheckFinding => finProtectorCheckFinding(CheckType::UnheldKey, 'key.'.$n), range(1, 12)),
    ]);

    expect($result->errors())->toBe(1)
        ->and($result->warnings())->toBe(2)
        ->and($result->accepted())->toBe(2)
        ->and($result->notes())->toBe(2)
        ->and((new CheckResult([finProtectorCheckFinding(CheckType::UnheldKey)]))->notes())->toBe(1)
        ->and((new CheckResult([finProtectorCheckFinding(CheckType::NoRow)]))->notes())->toBe(0);
});

it('is empty only where nothing was found and nothing was skipped', function (): void {
    expect((new CheckResult([]))->isEmpty())->toBeTrue()
        ->and((new CheckResult([finProtectorCheckFinding(CheckType::NoPolicy, accepted: true)]))->isEmpty())->toBeFalse()
        ->and((new CheckResult([finProtectorCheckFinding(CheckType::UnheldKey)]))->isEmpty())->toBeFalse()
        ->and((new CheckResult([], [['part' => CheckResult::ROWS, 'reason' => 'no database']]))->isEmpty())->toBeFalse()
        ->and(CheckResult::ROWS)->toBe('rows');
});

it('exits by what was found: :dataset', function (array $findings, bool $skipped, int $plain, int $strict): void {
    $result = new CheckResult(
        array_map(static fn (array $finding): CheckFinding => finProtectorCheckFinding(CheckType::from($finding[0]), accepted: $finding[1]), $findings),
        $skipped ? [['part' => CheckResult::ROWS, 'reason' => 'no database']] : [],
    );

    expect($result->exitCode(false))->toBe($plain)
        ->and($result->exitCode(true))->toBe($strict);
})->with([
    'nothing' => [[], false, 0, 0],
    'notes only' => [[['custom-rule', false], ['unheld-key', false]], false, 0, 0],
    'accepted findings only' => [[['no-policy', true], ['no-row', true]], false, 0, 0],
    'a warning' => [[['no-row', false]], false, 0, 1],
    'a skipped part' => [[], true, 0, 1],
    'an error' => [[['no-policy', false]], false, 1, 1],
    'an accepted error beside a warning' => [[['no-policy', true], ['no-row', false]], false, 0, 1],
    'an accepted warning alone' => [[['no-row', true]], false, 0, 0],
]);

it('puts errors before warnings before notes, and inside a level orders by subject, then type, then guard, as bytes', function (): void {
    $order = static fn (array $findings): array => array_map(
        static fn (CheckFinding $finding): string => implode(' ', [$finding->type->value, $finding->subject, $finding->guard ?? '-']),
        CheckResult::inOrder($findings),
    );

    expect($order([
        finProtectorCheckFinding(CheckType::UnheldKey, 'A'),
        finProtectorCheckFinding(CheckType::NoRow, 'A'),
        finProtectorCheckFinding(CheckType::NoPolicy, 'z', accepted: true),
        finProtectorCheckFinding(CheckType::NoPolicy, 'y'),
    ]))->toBe(['no-policy y -', 'no-policy z -', 'no-row A -', 'unheld-key A -'])
        ->and($order([
            finProtectorCheckFinding(CheckType::NoPolicy, 'b'),
            finProtectorCheckFinding(CheckType::NoPolicy, 'B'),
            finProtectorCheckFinding(CheckType::NoPolicy, 'a'),
        ]))->toBe(['no-policy B -', 'no-policy a -', 'no-policy b -'])
        // The type by its name, not by its place in the table.
        ->and($order([
            finProtectorCheckFinding(CheckType::SameKey, 'a'),
            finProtectorCheckFinding(CheckType::AbilityName, 'a'),
        ]))->toBe(['ability-name a -', 'same-key a -'])
        ->and($order([
            finProtectorCheckFinding(CheckType::NoRow, 'a', guard: 'web'),
            finProtectorCheckFinding(CheckType::NoRow, 'a', guard: 'counter'),
            finProtectorCheckFinding(CheckType::NoRow, 'a'),
        ]))->toBe(['no-row a -', 'no-row a counter', 'no-row a web'])
        // Subjects made of digits are compared as text too.
        ->and($order([
            finProtectorCheckFinding(CheckType::InvalidValue, '9'),
            finProtectorCheckFinding(CheckType::InvalidValue, '10'),
        ]))->toBe(['invalid-value 10 -', 'invalid-value 9 -']);
});

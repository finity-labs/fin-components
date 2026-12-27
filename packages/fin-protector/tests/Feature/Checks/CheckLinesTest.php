<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\CheckLines;
use FinityLabs\FinProtector\Checks\CheckResult;
use FinityLabs\FinProtector\Enums\CheckType;

/**
 * A result of the check as the lines a run prints, word for word and with
 * their blanks: what stands in which column, in what order, what a run that
 * asks for more prints in place of what, and the closing line. The results
 * are made by hand: no tree is built and no command runs.
 */

/** The way out of a key with no row, as the checker gives it. */
const FIN_PROTECTOR_CHECK_LINES_ROWS = 'php artisan fin-protector:generate --rows';

/** The way out of a row nothing declares, as the checker gives it. */
const FIN_PROTECTOR_CHECK_LINES_DECLARE = 'list the key under custom in config/fin-protector.php to declare it';

/**
 * The lines above the closing line, for a result of these findings.
 *
 * @param  list<CheckFinding>  $findings
 *
 * @return list<array{left: string, right: string}|string>
 */
function finProtectorCheckLinesOf(array $findings, bool $verbose = false, ?string $skipped = null): array
{
    return app(CheckLines::class)->lines(finProtectorCheckLinesResult($findings, $skipped), $verbose);
}

/**
 * A result made by hand, with the row checks skipped for the reason given.
 *
 * @param  list<CheckFinding>  $findings
 */
function finProtectorCheckLinesResult(array $findings, ?string $skipped = null): CheckResult
{
    return new CheckResult($findings, $skipped === null ? [] : [['part' => CheckResult::ROWS, 'reason' => $skipped]]);
}

/**
 * A key with no row.
 */
function finProtectorCheckLinesNoRow(string $key, string $guard = 'web', bool $accepted = false): CheckFinding
{
    return new CheckFinding(CheckType::NoRow, $key, "no row on {$guard}", FIN_PROTECTOR_CHECK_LINES_ROWS, guard: $guard, accepted: $accepted);
}

/**
 * A row nothing declares, held by as many roles as said.
 */
function finProtectorCheckLinesRow(string $name, int $roles = 0): CheckFinding
{
    return new CheckFinding(CheckType::UndeclaredRow, $name, 'declared by nothing; '.($roles === 1 ? '1 role' : "{$roles} roles"), FIN_PROTECTOR_CHECK_LINES_DECLARE, guard: 'web', roles: $roles);
}

/**
 * As many findings of one type as said, each about a subject of its own.
 *
 * @return list<CheckFinding>
 */
function finProtectorCheckLinesMany(CheckType $type, int $count, bool $accepted = false): array
{
    return array_map(
        static fn (int $number): CheckFinding => new CheckFinding($type, "subject {$number}", 'what is wrong', 'what settles it', guard: $type->needsRows() ? 'web' : null, roles: $type->needsRows() ? 0 : null, accepted: $accepted),
        $count === 0 ? [] : range(1, $count),
    );
}

it('prints an error and a warning as the level and the subject, then what is wrong and what settles it', function (bool $verbose): void {
    expect(finProtectorCheckLinesOf([
        new CheckFinding(CheckType::NoPolicy, 'App\Models\Tag', 'no policy, so it is open to every panel user', 'php artisan fin-protector:generate Tag'),
        new CheckFinding(CheckType::StaleKey, 'post.view', 'PostPolicy::view() checks view_post, and the editor shows post.view', 'change view_post to post.view in app/Policies/PostPolicy.php'),
        new CheckFinding(CheckType::NotChecked, 'App\Models\Post', 'its methods were not checked'),
        new CheckFinding(CheckType::RowInAnotherSpelling, 'post.view', 'its row on web is stored as POST.VIEW', 'pin POST.VIEW', guard: 'web'),
    ], $verbose))->toBe([
        ['left' => 'Error    App\Models\Tag', 'right' => 'no policy, so it is open to every panel user: php artisan fin-protector:generate Tag'],
        ['left' => 'Warning  post.view', 'right' => 'PostPolicy::view() checks view_post, and the editor shows post.view: change view_post to post.view in app/Policies/PostPolicy.php'],
        // No way out, and no colon after the text.
        ['left' => 'Warning  App\Models\Post', 'right' => 'its methods were not checked'],
        ['left' => 'Warning  post.view', 'right' => 'its row on web is stored as POST.VIEW: pin POST.VIEW'],
    ]);
})->with(['a plain run' => [false], 'with -v' => [true]]);

it('prints errors, warnings, the skipped part, notes and then what was accepted, and sorts nothing inside a level', function (): void {
    $findings = [
        new CheckFinding(CheckType::NoPolicy, 'z', 'one', 'a'),
        new CheckFinding(CheckType::NoPolicy, 'c', 'accepted error', 'b', accepted: true),
        new CheckFinding(CheckType::NoMethod, 'a', 'two', 'c'),
        new CheckFinding(CheckType::AnswersYes, 'y', 'three', 'd'),
        new CheckFinding(CheckType::StaleKey, 'd', 'accepted warning', 'e', accepted: true),
        new CheckFinding(CheckType::StaleKey, 'b', 'four', 'f'),
        new CheckFinding(CheckType::CustomRule, 'x', 'does not check x'),
        new CheckFinding(CheckType::UnusedPolicyFile, 'w', 'in force for no model'),
    ];
    $found = [
        ['left' => 'Error    z', 'right' => 'one: a'],
        ['left' => 'Error    a', 'right' => 'two: c'],
        ['left' => 'Warning  y', 'right' => 'three: d'],
        ['left' => 'Warning  b', 'right' => 'four: f'],
        ['left' => 'Skipped  rows', 'right' => 'the permission tables are missing: the row checks did not run'],
    ];

    expect(finProtectorCheckLinesOf($findings, false, 'the permission tables are missing'))->toBe([
        ...$found,
        'Note     1 policy method that does not check its key',
        'Note     1 policy file in force for no model',
    ])
        ->and(finProtectorCheckLinesOf($findings, true, 'the permission tables are missing'))->toBe([
            ...$found,
            ['left' => 'Note     x', 'right' => 'does not check x'],
            ['left' => 'Note     w', 'right' => 'in force for no model'],
            ['left' => 'Accepted c', 'right' => 'no-policy: accepted error'],
            ['left' => 'Accepted d', 'right' => 'stale-key: accepted warning'],
        ]);
});

it('puts a subject in quotes that ends in a character the console drops, wherever it ends the column', function (string $subject, string $printed): void {
    expect(finProtectorCheckLinesOf([
        new CheckFinding(CheckType::NoMethod, $subject, 'no method', 'add it'),
        new CheckFinding(CheckType::StaleKey, $subject, 'an old key', 'change it'),
        new CheckFinding(CheckType::CustomRule, $subject, 'does not check it'),
        finProtectorCheckLinesNoRow($subject, accepted: true),
    ], true))->toBe([
        ['left' => "Error    {$printed}", 'right' => 'no method: add it'],
        ['left' => "Warning  {$printed}", 'right' => 'an old key: change it'],
        ['left' => "Note     {$printed}", 'right' => 'does not check it'],
        ['left' => "Accepted {$printed}", 'right' => 'no-row: no row on web'],
    ]);
})->with([
    'a full stop' => ['post.', "'post.'"],
    'a question mark' => ['post?', "'post?'"],
    'an exclamation mark' => ['post!', "'post!'"],
    'a colon' => ['post:', "'post:'"],
    'none of the four' => ['a.b:c!d?e', 'a.b:c!d?e'],
]);

it('needs no quotes for a key its guard follows', function (): void {
    expect(finProtectorCheckLinesOf([
        finProtectorCheckLinesNoRow('post.'),
        finProtectorCheckLinesRow('old:'),
        new CheckFinding(CheckType::UnheldKey, 'post?', 'no role holds it', guard: 'web', roles: 0),
    ], true))->toBe([
        ['left' => 'Warning  post. [web]', 'right' => 'no row on web: '.FIN_PROTECTOR_CHECK_LINES_ROWS],
        ['left' => 'Note     old: [web]', 'right' => 'declared by nothing; 0 roles'],
        ['left' => 'Note     post? [web]', 'right' => 'no role holds it'],
    ]);
});

it('counts the keys with no row on one line per guard, where the first of them stands', function (): void {
    expect(finProtectorCheckLinesOf([
        new CheckFinding(CheckType::AnswersYes, 'a', 'one', 'x'),
        finProtectorCheckLinesNoRow('b', 'web'),
        new CheckFinding(CheckType::AnswersYes, 'c', 'two', 'y'),
        finProtectorCheckLinesNoRow('d', 'counter'),
        finProtectorCheckLinesNoRow('e', 'web'),
        finProtectorCheckLinesNoRow('f', 'Web'),
    ]))->toBe([
        ['left' => 'Warning  a', 'right' => 'one: x'],
        // The guards as bytes: a capital letter first.
        ['left' => 'Warning  Web', 'right' => '1 key has no row: '.FIN_PROTECTOR_CHECK_LINES_ROWS],
        ['left' => 'Warning  counter', 'right' => '1 key has no row: '.FIN_PROTECTOR_CHECK_LINES_ROWS],
        ['left' => 'Warning  web', 'right' => '2 keys have no row: '.FIN_PROTECTOR_CHECK_LINES_ROWS],
        ['left' => 'Warning  c', 'right' => 'two: y'],
    ]);
});

it('leaves an accepted key out of its guard\'s number, and a guard whose keys are all accepted out of the lines', function (): void {
    expect(finProtectorCheckLinesOf([
        finProtectorCheckLinesNoRow('a', 'counter', accepted: true),
        finProtectorCheckLinesNoRow('a', 'web', accepted: true),
        finProtectorCheckLinesNoRow('b', 'web'),
    ]))->toBe([['left' => 'Warning  web', 'right' => '1 key has no row: '.FIN_PROTECTOR_CHECK_LINES_ROWS]]);
});

it('lists each key with no row under -v, in place of the guard\'s line', function (): void {
    expect(finProtectorCheckLinesOf([
        finProtectorCheckLinesNoRow('b', 'web'),
        new CheckFinding(CheckType::AnswersYes, 'c', 'two', 'y'),
        finProtectorCheckLinesNoRow('d', 'counter'),
        finProtectorCheckLinesNoRow('d', 'web', accepted: true),
    ], true))->toBe([
        ['left' => 'Warning  b [web]', 'right' => 'no row on web: '.FIN_PROTECTOR_CHECK_LINES_ROWS],
        ['left' => 'Warning  c', 'right' => 'two: y'],
        ['left' => 'Warning  d [counter]', 'right' => 'no row on counter: '.FIN_PROTECTOR_CHECK_LINES_ROWS],
        ['left' => 'Accepted d', 'right' => 'no-row: no row on web'],
    ]);
});

it('counts each kind of note on one line, in one order, whatever the order of the notes', function (): void {
    expect(finProtectorCheckLinesOf([
        ...finProtectorCheckLinesMany(CheckType::UnusedPolicyFile, 2),
        ...finProtectorCheckLinesMany(CheckType::UnheldKey, 12),
        finProtectorCheckLinesRow('a', 2),
        finProtectorCheckLinesRow('b'),
        finProtectorCheckLinesRow('c', 1),
        ...finProtectorCheckLinesMany(CheckType::CustomRule, 3),
    ]))->toBe([
        'Note     3 policy methods that do not check their key',
        'Note     3 rows that nothing declares, 2 held by a role: list a key under custom in config/fin-protector.php to declare it',
        'Note     12 keys that no role holds',
        'Note     2 policy files in force for no model',
    ]);
});

it('words the line of a kind that has one note', function (CheckType $type, string $line): void {
    expect(finProtectorCheckLinesOf(finProtectorCheckLinesMany($type, 1)))->toBe(["Note     {$line}"]);
})->with([
    'a rule of the developer\'s own' => [CheckType::CustomRule, '1 policy method that does not check its key'],
    'a row nothing declares' => [CheckType::UndeclaredRow, '1 row that nothing declares, 0 held by a role: list a key under custom in config/fin-protector.php to declare it'],
    'a key no role holds' => [CheckType::UnheldKey, '1 key that no role holds'],
    'a policy file in force for no model' => [CheckType::UnusedPolicyFile, '1 policy file in force for no model'],
]);

it('lists each note under -v, with its guard where it is about a row or a key', function (): void {
    expect(finProtectorCheckLinesOf([
        new CheckFinding(CheckType::CustomRule, 'App\Policies\PostPolicy::before', 'may answer before any method'),
        new CheckFinding(CheckType::CustomRule, 'App\Policies\PostPolicy::view', 'does not check post.view'),
        new CheckFinding(CheckType::UnusedPolicyFile, 'app/Policies/OldPolicy.php', 'in force for no model'),
        finProtectorCheckLinesRow('export-reports', 2),
        finProtectorCheckLinesRow('import-reports', 1),
        new CheckFinding(CheckType::UnheldKey, 'post.publish', 'no role holds it', guard: 'counter', roles: 0),
    ], true))->toBe([
        ['left' => 'Note     App\Policies\PostPolicy::before', 'right' => 'may answer before any method'],
        ['left' => 'Note     App\Policies\PostPolicy::view', 'right' => 'does not check post.view'],
        ['left' => 'Note     app/Policies/OldPolicy.php', 'right' => 'in force for no model'],
        ['left' => 'Note     export-reports [web]', 'right' => 'declared by nothing; 2 roles'],
        ['left' => 'Note     import-reports [web]', 'right' => 'declared by nothing; 1 role'],
        ['left' => 'Note     post.publish [counter]', 'right' => 'no role holds it'],
    ]);
});

it('closes on the count: :dataset', function (Closure $findings, ?string $skipped, string $closing): void {
    expect(app(CheckLines::class)->closing(finProtectorCheckLinesResult($findings(), $skipped)))->toBe($closing);
})->with([
    'nothing found and the rows skipped' => [static fn (): array => [], 'why', '0 errors, 0 warnings, 0 notes. Row checks skipped.'],
    'one of each' => [static fn (): array => [
        ...finProtectorCheckLinesMany(CheckType::NoPolicy, 1),
        ...finProtectorCheckLinesMany(CheckType::StaleKey, 1),
        ...finProtectorCheckLinesMany(CheckType::CustomRule, 1),
    ], null, '1 error, 1 warning, 1 note.'],
    'two kinds of note that stand for nineteen, and three accepted' => [static fn (): array => [
        ...finProtectorCheckLinesMany(CheckType::NoPolicy, 2),
        ...finProtectorCheckLinesMany(CheckType::NoMethod, 1, accepted: true),
        ...finProtectorCheckLinesMany(CheckType::StaleKey, 2, accepted: true),
        ...finProtectorCheckLinesMany(CheckType::UndeclaredRow, 7),
        ...finProtectorCheckLinesMany(CheckType::UnheldKey, 12),
    ], null, '2 errors, 0 warnings, 2 notes. 3 accepted.'],
    'all of it' => [static fn (): array => [
        ...finProtectorCheckLinesMany(CheckType::NoPolicy, 3),
        ...finProtectorCheckLinesMany(CheckType::StaleKey, 2),
        ...finProtectorCheckLinesMany(CheckType::AnswersYes, 1, accepted: true),
        ...finProtectorCheckLinesMany(CheckType::CustomRule, 5),
    ], 'why', '3 errors, 2 warnings, 1 note. 1 accepted. Row checks skipped.'],
    'accepted findings only' => [static fn (): array => finProtectorCheckLinesMany(CheckType::NoPolicy, 1, accepted: true), null, '0 errors, 0 warnings, 0 notes. 1 accepted.'],
]);

it('counts every key with no row, also where one line stands for them', function (): void {
    $findings = finProtectorCheckLinesMany(CheckType::NoRow, 61);

    expect(finProtectorCheckLinesOf($findings))->toBe([['left' => 'Warning  web', 'right' => '61 keys have no row: what settles it']])
        ->and(app(CheckLines::class)->closing(finProtectorCheckLinesResult($findings)))->toBe('0 errors, 61 warnings, 0 notes.');
});

it('names as many notes in the count as a plain run has lines for them', function (): void {
    $findings = [
        ...finProtectorCheckLinesMany(CheckType::CustomRule, 3),
        ...finProtectorCheckLinesMany(CheckType::UndeclaredRow, 2),
        ...finProtectorCheckLinesMany(CheckType::UnheldKey, 4),
        ...finProtectorCheckLinesMany(CheckType::UnusedPolicyFile, 1),
    ];
    $lines = finProtectorCheckLinesOf($findings);

    expect(array_filter($lines, static fn (array|string $line): bool => is_string($line) && str_starts_with($line, 'Note')))->toHaveCount(4)
        ->and($lines)->toHaveCount(4)
        ->and(finProtectorCheckLinesOf($findings, true))->toHaveCount(10)
        ->and(app(CheckLines::class)->closing(finProtectorCheckLinesResult($findings)))->toBe('0 errors, 0 warnings, 4 notes.');
});

it('has no line for a result that is empty, and says that nothing was found', function (): void {
    expect(finProtectorCheckLinesOf([]))->toBe([])
        ->and(finProtectorCheckLinesOf([], true))->toBe([])
        ->and(app(CheckLines::class)->closing(finProtectorCheckLinesResult([])))->toBe('Nothing found.');
});

it('has no line for accepted findings on a plain run', function (): void {
    expect(finProtectorCheckLinesOf(finProtectorCheckLinesMany(CheckType::NoPolicy, 2, accepted: true)))->toBe([]);
});

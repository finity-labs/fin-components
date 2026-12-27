<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\AcceptList;
use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\CheckResult;
use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Tests\Fixtures\Checks\EveryFinding;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;

/**
 * The accept list of the config: which findings an entry accepts, what is
 * said of an entry that names nothing found or is written wrong, and what
 * an accepted finding does to the counts and the exit code.
 *
 * The first tests hand the list findings made by hand. The last ones run
 * the whole check on a tree.
 */

/** The model of the findings made by hand. It is only a name here. */
const FIN_PROTECTOR_ACCEPT_POST = 'App\Models\Blog\Post';

/** How the list is written, as each way out for a list of the wrong form gives it. */
const FIN_PROTECTOR_ACCEPT_FORM = "write it as 'accept' => ['<type>' => ['<subject>']] in config/fin-protector.php";

/**
 * The findings after the list was applied. The list is the value of
 * check.accept.
 *
 * @param  list<CheckFinding>  $findings
 *
 * @return list<CheckFinding>
 */
function finProtectorAcceptApplied(mixed $accept, array $findings, bool $rowsSkipped = false): array
{
    config()->set('fin-protector.check', ['accept' => $accept]);

    return app(AcceptList::class)->apply($findings, $rowsSkipped);
}

/**
 * A finding made by hand.
 */
function finProtectorAcceptFinding(CheckType $type, string $subject, ?string $guard = null, ?string $model = null): CheckFinding
{
    return new CheckFinding($type, $subject, 'what is wrong', 'what settles it', 'app/a-file.php', $guard, $model);
}

/**
 * The type, the subject and whether it is accepted, of each finding.
 *
 * @param  list<CheckFinding>  $findings
 *
 * @return list<array{0: CheckType, 1: string, 2: bool}>
 */
function finProtectorAcceptList(array $findings): array
{
    return array_map(static fn (CheckFinding $finding): array => [$finding->type, $finding->subject, $finding->accepted], $findings);
}

/**
 * A tree with one error and no warning: a model whose resource has no
 * policy. Every key has its row. Returns the model.
 */
function finProtectorAcceptHost(): string
{
    $tree = HostTree::make();
    $model = $tree->model('Models\\Tag');
    $tree->resource($model, only: ['viewAny']);
    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();

    return $model;
}

it('accepts the finding an entry names by type and subject, and leaves every other as it was', function (): void {
    $named = finProtectorAcceptFinding(CheckType::NoMethod, 'post.publish', model: FIN_PROTECTOR_ACCEPT_POST);
    $other = finProtectorAcceptFinding(CheckType::NoMethod, 'post.archive', model: FIN_PROTECTOR_ACCEPT_POST);

    expect(finProtectorAcceptApplied([CheckType::NoMethod->value => ['post.publish']], [$other, $named]))->toEqual([$other, $named->with(accepted: true)]);
});

it('accepts nothing of another type on the same subject', function (): void {
    $finding = finProtectorAcceptFinding(CheckType::StaleKey, 'post.view');

    expect(finProtectorAcceptList(finProtectorAcceptApplied([CheckType::AnswersYes->value => ['post.view']], [$finding])))->toBe([
        [CheckType::StaleKey, 'post.view', false],
        [CheckType::UnmatchedAcceptEntry, 'answers-yes: post.view', false],
    ]);
});

it('accepts every finding of the type on the subject with one entry', function (): void {
    $findings = [
        finProtectorAcceptFinding(CheckType::NoRow, 'post.view', 'web'),
        finProtectorAcceptFinding(CheckType::NoRow, 'post.view', 'counter'),
    ];

    expect(finProtectorAcceptList(finProtectorAcceptApplied([CheckType::NoRow->value => ['post.view']], $findings)))->toBe([
        [CheckType::NoRow, 'post.view', true],
        [CheckType::NoRow, 'post.view', true],
    ]);
});

it('takes a class name with or without a leading backslash and in any case', function (string $entry, string $subject, ?string $model): void {
    $finding = finProtectorAcceptFinding(CheckType::NoPolicy, $subject, model: $model);

    expect(finProtectorAcceptList(finProtectorAcceptApplied([CheckType::NoPolicy->value => [$entry]], [$finding])))->toBe([[CheckType::NoPolicy, $subject, true]]);
})->with([
    'as it is' => ['App\Models\Blog\Post', FIN_PROTECTOR_ACCEPT_POST, FIN_PROTECTOR_ACCEPT_POST],
    'with a leading backslash' => ['\App\Models\Blog\Post', FIN_PROTECTOR_ACCEPT_POST, FIN_PROTECTOR_ACCEPT_POST],
    'in lower case' => ['app\models\blog\post', FIN_PROTECTOR_ACCEPT_POST, FIN_PROTECTOR_ACCEPT_POST],
    'a class that is no model' => ['\app\filament\OldPage', 'App\Filament\OldPage', null],
    'a model with no namespace' => ['post', 'Post', '\Post'],
]);

it('takes the class of a model\'s ability in any case, and the ability exactly', function (string $entry, bool $accepted): void {
    $finding = finProtectorAcceptFinding(CheckType::NoMethod, FIN_PROTECTOR_ACCEPT_POST.'::publishNow', model: FIN_PROTECTOR_ACCEPT_POST);

    expect(finProtectorAcceptApplied([CheckType::NoMethod->value => [$entry]], [$finding])[0]->accepted)->toBe($accepted);
})->with([
    'the class in lower case, with a leading backslash' => ['\app\models\blog\post::publishNow', true],
    'the ability in lower case' => ['App\Models\Blog\Post::publishnow', false],
    'the class alone' => ['App\Models\Blog\Post', false],
]);

it('takes a key exactly, and says of one in another case that it names nothing', function (): void {
    $finding = finProtectorAcceptFinding(CheckType::StaleKey, 'post.view', model: FIN_PROTECTOR_ACCEPT_POST);

    expect(finProtectorAcceptList(finProtectorAcceptApplied([CheckType::StaleKey->value => ['Post.View']], [$finding])))->toBe([
        [CheckType::StaleKey, 'post.view', false],
        [CheckType::UnmatchedAcceptEntry, 'stale-key: Post.View', false],
    ]);
});

it('takes any spelling for keys that differ only in case', function (string $entry): void {
    $finding = finProtectorAcceptFinding(CheckType::CaseOnly, 'ÉTAT.View');

    expect(finProtectorAcceptList(finProtectorAcceptApplied([CheckType::CaseOnly->value => [$entry]], [$finding])))->toBe([[CheckType::CaseOnly, 'ÉTAT.View', true]]);
})->with(['ÉTAT.View', 'état.view']);

it('warns of each entry that names nothing found, beside one that does', function (): void {
    $finding = finProtectorAcceptFinding(CheckType::NoPolicy, FIN_PROTECTOR_ACCEPT_POST, model: FIN_PROTECTOR_ACCEPT_POST);

    $applied = finProtectorAcceptApplied([
        CheckType::NoPolicy->value => ['\App\Models\Gone', FIN_PROTECTOR_ACCEPT_POST],
        CheckType::StaleKey->value => ['post.gone'],
    ], [$finding]);

    expect(finProtectorAcceptList($applied))->toBe([
        [CheckType::NoPolicy, FIN_PROTECTOR_ACCEPT_POST, true],
        [CheckType::UnmatchedAcceptEntry, 'no-policy: \App\Models\Gone', false],
        [CheckType::UnmatchedAcceptEntry, 'stale-key: post.gone', false],
    ])
        ->and($applied[1]->level())->toBe(CheckLevel::Warning)
        ->and($applied[1]->text)->toBe('names nothing that was found')
        ->and($applied[1]->wayOut)->toBe('remove the entry from check.accept in config/fin-protector.php');
});

it('counts two spellings of one subject as two entries that both name it', function (): void {
    $finding = finProtectorAcceptFinding(CheckType::NoPolicy, FIN_PROTECTOR_ACCEPT_POST, model: FIN_PROTECTOR_ACCEPT_POST);

    expect(finProtectorAcceptApplied([CheckType::NoPolicy->value => [FIN_PROTECTOR_ACCEPT_POST, '\\'.FIN_PROTECTOR_ACCEPT_POST]], [$finding]))->toHaveCount(1);
});

it('does not judge an entry that only the rows can settle where they were not read', function (): void {
    $accept = [
        CheckType::NoRow->value => ['post.view'],
        CheckType::RowInAnotherSpelling->value => ['post.view'],
        CheckType::NoPolicy->value => ['App\Models\Gone'],
    ];

    expect(finProtectorAcceptList(finProtectorAcceptApplied($accept, [], rowsSkipped: true)))->toBe([[CheckType::UnmatchedAcceptEntry, 'no-policy: App\Models\Gone', false]])
        ->and(finProtectorAcceptApplied($accept, []))->toHaveCount(3);
});

it('warns of a mistake in the list and throws nothing', function (mixed $check, string $subject, string $text, string $wayOut): void {
    config()->set('fin-protector.check', $check);

    $applied = app(AcceptList::class)->apply([finProtectorAcceptFinding(CheckType::CustomRule, 'PostPolicy::view')], false);

    expect($applied)->toHaveCount(2)
        ->and($applied[1]->type)->toBe(CheckType::InvalidAcceptEntry)
        ->and($applied[1]->level())->toBe(CheckLevel::Warning)
        ->and($applied[1]->accepted)->toBeFalse()
        ->and([$applied[1]->subject, $applied[1]->text, $applied[1]->wayOut])->toBe([$subject, $text, $wayOut]);
})->with(function (): array {
    $remove = 'remove it from check.accept in config/fin-protector.php';
    $correct = 'write the subject as check prints it, or remove it';
    $unknown = 'correct the name to accept in config/fin-protector.php, or remove it';
    $move = 'move it under check.accept in config/fin-protector.php';
    $gone = 'remove it from check in config/fin-protector.php';
    $of = static fn (mixed $subject): array => ['accept' => ['no-policy' => [$subject]]];

    return [
        'the block is a string' => ['no-policy', 'check.accept', 'check is no array, so no entry is read', FIN_PROTECTOR_ACCEPT_FORM],
        'the block is false' => [false, 'check.accept', 'check is no array, so no entry is read', FIN_PROTECTOR_ACCEPT_FORM],
        'a misspelled accept' => [['acept' => ['no-policy' => ['App\Models\Tag']]], 'check.acept', 'is not known, so nothing under it is read', $unknown],
        'a type straight under the block' => [['no-policy' => ['App\Models\Tag']], 'check.no-policy', 'is not known, so nothing under it is read', $move],
        'a note\'s type straight under the block' => [['custom-rule' => ['PostPolicy::view']], 'check.custom-rule', 'is not known, so nothing under it is read', $gone],
        'a type under the block with no name' => [['no-policy'], 'check.0', 'is not known, so nothing under it is read', $gone],
        'the list\'s own type straight under the block' => [['unmatched-accept-entry' => []], 'check.unmatched-accept-entry', 'is not known, so nothing under it is read', $gone],
        'the list is a string' => [['accept' => 'no-policy'], 'check.accept', 'check.accept is no array, so no entry is read', FIN_PROTECTOR_ACCEPT_FORM],
        'a bare type' => [['accept' => ['no-policy']], 'check.accept', 'an entry names no type (no-policy)', FIN_PROTECTOR_ACCEPT_FORM],
        'a bare list' => [['accept' => [['no-policy']]], 'check.accept', 'an entry names no type', FIN_PROTECTOR_ACCEPT_FORM],
        'an empty type' => [['accept' => ['' => ['App\Models\Tag']]], 'check.accept', 'an entry names no type', FIN_PROTECTOR_ACCEPT_FORM],
        'a type nobody knows' => [['accept' => ['no-polcy' => ['App\Models\Tag']]], 'no-polcy', 'is no type of a finding', 'correct the name under check.accept in config/fin-protector.php'],
        'a note, custom-rule' => [['accept' => ['custom-rule' => ['PostPolicy::view']]], 'custom-rule', 'is a note, which never fails a run', $remove],
        'a note, undeclared-row' => [['accept' => ['undeclared-row' => ['post.view']]], 'undeclared-row', 'is a note, which never fails a run', $remove],
        'a note, unheld-key' => [['accept' => ['unheld-key' => ['post.view']]], 'unheld-key', 'is a note, which never fails a run', $remove],
        'a note, unused-policy-file' => [['accept' => ['unused-policy-file' => ['app/Policies/A.php']]], 'unused-policy-file', 'is a note, which never fails a run', $remove],
        'the list\'s own unmatched-accept-entry' => [['accept' => ['unmatched-accept-entry' => ['no-policy: App\Models\Tag']]], 'unmatched-accept-entry', 'cannot be accepted', $remove],
        'the list\'s own invalid-accept-entry' => [['accept' => ['invalid-accept-entry' => ['check.accept']]], 'invalid-accept-entry', 'cannot be accepted', $remove],
        'a type with a string' => [['accept' => ['no-policy' => 'App\Models\Tag']], 'no-policy', 'its value is no list of subjects', 'write the subjects as a list'],
        'a subject that is a number' => [$of(7), 'no-policy', 'its subject 1 is no text', $correct],
        'a subject that is a boolean' => [$of(true), 'no-policy', 'its subject 1 is no text', $correct],
        'a subject that is null' => [$of(null), 'no-policy', 'its subject 1 is no text', $correct],
        'a subject that is an array' => [$of(['App\Models\Tag']), 'no-policy', 'its subject 1 is no text', $correct],
        'a subject that is empty' => [$of(''), 'no-policy', 'its subject 1 is no text', $correct],
    ];
});

it('reads the entries beside a mistake, and counts the subjects from one', function (): void {
    $finding = finProtectorAcceptFinding(CheckType::NoPolicy, FIN_PROTECTOR_ACCEPT_POST, model: FIN_PROTECTOR_ACCEPT_POST);

    $applied = finProtectorAcceptApplied([
        'no-polcy' => ['App\Models\Tag'],
        CheckType::StaleKey->value => 'post.view',
        CheckType::NoPolicy->value => ['here' => FIN_PROTECTOR_ACCEPT_POST, 'there' => 7],
    ], [$finding]);

    expect(finProtectorAcceptList($applied))->toBe([
        [CheckType::NoPolicy, FIN_PROTECTOR_ACCEPT_POST, true],
        [CheckType::InvalidAcceptEntry, 'no-polcy', false],
        [CheckType::InvalidAcceptEntry, 'stale-key', false],
        [CheckType::InvalidAcceptEntry, 'no-policy', false],
    ])->and($applied[3]->text)->toBe('its subject 2 is no text');
});

it('names each key of the block that is not accept, and reads the list beside it', function (): void {
    $finding = finProtectorAcceptFinding(CheckType::NoPolicy, FIN_PROTECTOR_ACCEPT_POST, model: FIN_PROTECTOR_ACCEPT_POST);

    config()->set('fin-protector.check', [
        'acept' => ['stale-key' => ['post.view']],
        'accept' => ['no-policy' => [FIN_PROTECTOR_ACCEPT_POST]],
        'no-method' => ['post.publish'],
        'Accept' => null,
    ]);

    $applied = app(AcceptList::class)->apply([$finding], false);

    // Nothing under the three is read as an entry, so none of it is called unmatched.
    expect(finProtectorAcceptList($applied))->toBe([
        [CheckType::NoPolicy, FIN_PROTECTOR_ACCEPT_POST, true],
        [CheckType::InvalidAcceptEntry, 'check.acept', false],
        [CheckType::InvalidAcceptEntry, 'check.no-method', false],
        [CheckType::InvalidAcceptEntry, 'check.Accept', false],
    ]);
});

it('sends no list where a second key of its name would drop one', function (array $check, array $wayOuts): void {
    config()->set('fin-protector.check', $check);

    $mistakes = array_values(array_filter(app(AcceptList::class)->apply([], false), static fn (CheckFinding $finding): bool => $finding->type === CheckType::InvalidAcceptEntry));

    expect(array_map(static fn (CheckFinding $finding): string => $finding->wayOut, $mistakes))->toBe($wayOuts);
})->with(static function (): array {
    $rename = 'correct the name to accept in config/fin-protector.php, or remove it';
    $entries = 'move its entries under check.accept in config/fin-protector.php, or remove it';
    $move = 'move it under check.accept in config/fin-protector.php';
    $lists = ['no-policy' => ['App\Models\Tag']];

    return [
        'accept stands after it' => [['acept' => $lists, 'accept' => $lists], [$entries]],
        'accept stands before it' => [['accept' => $lists, 'acept' => $lists], [$entries]],
        'accept is null' => [['acept' => $lists, 'accept' => null], [$entries]],
        'two misspelled ones' => [['acept' => $lists, 'acccept' => $lists], [$rename, $entries]],
        'a type accept does not have' => [['accept' => $lists, 'no-method' => ['post.publish']], [$move]],
        'a type accept has' => [['accept' => $lists, 'no-policy' => ['App\Models\Post']], ['move its entries to no-policy under check.accept in config/fin-protector.php']],
    ];
});

it('names an unknown key beside a list of the wrong form too', function (): void {
    expect(finProtectorAcceptList((static function (): array {
        config()->set('fin-protector.check', ['acept' => [], 'accept' => 'no-policy']);

        return app(AcceptList::class)->apply([], false);
    })()))->toBe([[CheckType::InvalidAcceptEntry, 'check.acept', false], [CheckType::InvalidAcceptEntry, 'check.accept', false]]);
});

it('fails a strict run on a misspelled accept, whose finding stays open', function (): void {
    $model = finProtectorAcceptHost();
    config()->set('fin-protector.check', ['acept' => ['no-policy' => [$model]]]);

    $result = app(Checker::class)->result();

    expect([$result->errors(), $result->warnings(), $result->accepted()])->toBe([1, 1, 0]);

    config()->set('fin-protector.check', ['accept' => ['no-policy' => [$model]], 'acept' => []]);

    $result = app(Checker::class)->result();

    expect([$result->errors(), $result->warnings(), $result->accepted()])->toBe([0, 1, 1])
        ->and([$result->exitCode(false), $result->exitCode(true)])->toBe([0, 1]);
});

it('takes a missing or empty list for no entry, and says nothing of it', function (mixed $check): void {
    config()->set('fin-protector', [...Arr::except((array) config('fin-protector'), ['check']), ...($check === 'missing' ? [] : ['check' => $check])]);

    $finding = finProtectorAcceptFinding(CheckType::NoPolicy, FIN_PROTECTOR_ACCEPT_POST);

    expect(config()->has('fin-protector.check'))->toBe($check !== 'missing')
        ->and(app(AcceptList::class)->apply([$finding], false))->toEqual([$finding]);
})->with([
    'a config cached before the update' => ['missing'],
    'null' => [null],
    'an empty block' => [[]],
    'a list that is null' => [['accept' => null]],
    'an empty list' => [['accept' => []]],
    'a type with no subject' => [['accept' => ['no-policy' => []]]],
    'a type that is null' => [['accept' => ['no-policy' => null]]],
]);

it('never accepts what it says of itself', function (): void {
    $applied = finProtectorAcceptApplied([
        CheckType::NoPolicy->value => ['App\Models\Gone'],
        CheckType::UnmatchedAcceptEntry->value => ['no-policy: App\Models\Gone'],
        CheckType::InvalidAcceptEntry->value => ['unmatched-accept-entry', 'invalid-accept-entry'],
    ], []);

    expect(finProtectorAcceptList($applied))->toBe([
        [CheckType::InvalidAcceptEntry, 'unmatched-accept-entry', false],
        [CheckType::InvalidAcceptEntry, 'invalid-accept-entry', false],
        [CheckType::UnmatchedAcceptEntry, 'no-policy: App\Models\Gone', false],
    ]);
});

it('hands a note on as it is, also where an entry names it', function (): void {
    $note = finProtectorAcceptFinding(CheckType::CustomRule, 'App\Policies\PostPolicy::view');

    expect(finProtectorAcceptApplied([CheckType::CustomRule->value => ['App\Policies\PostPolicy::view']], [$note])[0])->toBe($note);
});

it('reads the list each time it is asked', function (): void {
    $finding = finProtectorAcceptFinding(CheckType::StaleKey, 'post.view');
    $list = app(AcceptList::class);

    config()->set('fin-protector.check', ['accept' => [CheckType::StaleKey->value => ['post.view']]]);
    $first = $list->apply([$finding], false);
    config()->set('fin-protector.check', []);

    expect($first[0]->accepted)->toBeTrue()
        ->and($list->apply([$finding], false)[0]->accepted)->toBeFalse();
});

it('keeps an accepted error in the result, and lets it fail neither a plain nor a strict run', function (): void {
    $model = finProtectorAcceptHost();
    $before = app(Checker::class)->result();

    config()->set('fin-protector.check.accept', [CheckType::NoPolicy->value => [$model]]);
    $result = app(Checker::class)->result();

    expect([$before->errors(), $before->warnings(), $before->accepted(), $before->exitCode(false)])->toBe([1, 0, 0, 1])
        ->and(finProtectorAcceptList($result->findings))->toContain([CheckType::NoPolicy, $model, true])
        ->and([$result->errors(), $result->warnings(), $result->accepted()])->toBe([0, 0, 1])
        ->and([$result->exitCode(false), $result->exitCode(true)])->toBe([0, 0])
        ->and($result->isEmpty())->toBeFalse();
});

it('fails a strict run on an entry that names nothing found', function (): void {
    $model = finProtectorAcceptHost();
    config()->set('fin-protector.check.accept', [CheckType::NoPolicy->value => [$model, 'App\Models\Gone']]);

    $result = app(Checker::class)->result();

    expect([$result->errors(), $result->warnings(), $result->accepted()])->toBe([0, 1, 1])
        ->and([$result->exitCode(false), $result->exitCode(true)])->toBe([0, 1]);
});

it('says nothing of an entry about the rows where the tables are missing', function (): void {
    $model = finProtectorAcceptHost();
    Schema::disableForeignKeyConstraints();

    foreach (['role_has_permissions', 'model_has_permissions', 'model_has_roles', 'permissions', 'roles'] as $table) {
        Schema::drop($table);
    }

    Schema::enableForeignKeyConstraints();
    config()->set('fin-protector.check.accept', [CheckType::NoPolicy->value => [$model], CheckType::NoRow->value => ['some.key']]);

    $result = app(Checker::class)->result();

    expect($result->skipped)->toHaveCount(1)
        ->and([$result->errors(), $result->warnings(), $result->accepted()])->toBe([0, 0, 1])
        ->and(array_column($result->findings, 'type'))->not->toContain(CheckType::UnmatchedAcceptEntry);
});

it('accepts every error and warning by the subject the check gives it', function (): void {
    $host = EveryFinding::make();
    $accept = [];

    foreach ($host->expected() as $finding) {
        $accept[$finding['type']->value][] = $finding['subject'];
    }

    config()->set('fin-protector.check.accept', $accept);
    $result = app(Checker::class)->result();

    expect([$result->errors(), $result->warnings(), $result->accepted()])->toBe([0, 0, count($host->expected())])
        ->and([$result->exitCode(false), $result->exitCode(true)])->toBe([0, 0])
        ->and(array_column($result->findings, 'type'))->not->toContain(CheckType::UnmatchedAcceptEntry)
        ->not->toContain(CheckType::InvalidAcceptEntry);
});

it('puts what it says of itself among the warnings, in print order', function (): void {
    $host = EveryFinding::make();
    config()->set('fin-protector.check.accept', ['a-type' => [], CheckType::NoPolicy->value => ['App\Models\Gone']]);

    $result = app(Checker::class)->result();
    $levels = array_map(static fn (CheckFinding $finding): string => $finding->level()->value, $result->findings);

    expect($result->findings)->toBe(CheckResult::inOrder($result->findings))
        ->and(array_values(array_unique($levels)))->toBe(['error', 'warning', 'note'])
        ->and($result->warnings())->toBe(count(array_filter($host->expected(), static fn (array $finding): bool => $finding['type']->level() === CheckLevel::Warning)) + 2);
});

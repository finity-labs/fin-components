<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Tests\Fixtures\Checks\EveryFinding;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * What fin-protector:check --json hands to a machine: one object with fixed
 * keys, every finding in it on its own, and the numbers and the exit code of
 * a plain run. The keys are public, so they are written out here.
 */
beforeEach(function (): void {
    Process::fake();
});

/**
 * One run with --json: the exit code, the object, the text as printed.
 *
 * @param  array<string, mixed>  $parameters
 *
 * @return array{0: int, 1: array<string, mixed>, 2: string}
 */
function finProtectorCheckJsonRun(array $parameters = []): array
{
    [$exit, , $printed] = finProtectorCheck(['--json' => true, ...$parameters]);

    return [$exit, json_decode($printed, true, flags: JSON_THROW_ON_ERROR), $printed];
}

/**
 * A host with nothing to find: a model whose policy is whole, on both
 * panels, whose access permission is in force, with a row for each key and
 * a role that holds each. What is named is then taken away or added:
 *
 * - "open": a second model whose resource has no policy, an error
 * - "row": the first model's view key loses its row on web, a warning
 * - "tables": the permission tables are dropped, a skipped part
 *
 * @return string the second model
 */
function finProtectorCheckJsonHost(string ...$with): string
{
    finProtectorPanelsInForce();

    $tree = HostTree::make();
    $invoice = $tree->model('Models\\Invoice');
    $tag = $tree->model('Models\\Tag');
    $keys = finProtectorKeysOf($tree, $tree->resource($invoice, only: ['viewAny', 'view']));
    $tree->resource($invoice, only: ['viewAny', 'view'], panel: 'counter');

    $tree->policy('Policies\\InvoicePolicy', finProtectorPolicyCode($tree->root.'Policies\\InvoicePolicy', finProtectorMethods($keys), [User::class]));

    if (in_array('open', $with, true)) {
        $tree->resource($tag, only: ['viewAny']);
    }

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();

    if (in_array('row', $with, true)) {
        DB::table('permissions')->where('guard_name', 'web')->where('name', $keys['view'])->delete();
    }

    foreach (['web', 'counter'] as $guard) {
        app(PermissionRegistrar::class)->getRoleClass()::query()->create(['name' => 'editor', 'guard_name' => $guard])
            ->permissions()
            ->attach(DB::table('permissions')->where('guard_name', $guard)->pluck('id')->all());
    }

    if (in_array('tables', $with, true)) {
        finProtectorCheckJsonDropTables();
    }

    finProtectorNewProcess($tree);

    return $tag;
}

function finProtectorCheckJsonDropTables(): void
{
    Schema::disableForeignKeyConstraints();

    foreach (['role_has_permissions', 'model_has_permissions', 'model_has_roles', 'permissions', 'roles'] as $table) {
        Schema::drop($table);
    }

    Schema::enableForeignKeyConstraints();
}

/**
 * A host with one model whose policy throws the message given as PHP code
 * when it is made.
 *
 * @return string the model
 */
function finProtectorCheckJsonThrows(string $message): string
{
    $tree = HostTree::make();
    $memo = $tree->model('Models\\Memo');
    $tree->resource($memo, only: ['viewAny']);
    $tree->policy('Policies\\MemoPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\MemoPolicy',
        "    public function __construct()\n    {\n        throw new \\RuntimeException({$message});\n    }\n",
    ));
    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();

    return $memo;
}

/**
 * A finding as the object must hold it.
 *
 * @return array<string, mixed>
 */
function finProtectorCheckJsonFinding(CheckFinding $finding): array
{
    return [
        'level' => $finding->level()->value,
        'type' => $finding->type->value,
        'subject' => $finding->subject,
        'guard' => $finding->guard,
        'file' => $finding->file,
        'text' => $finding->text,
        'way_out' => $finding->wayOut,
        'accepted' => $finding->accepted,
        'count' => $finding->count,
    ];
}

/**
 * The closing line of a plain run, from the object's numbers.
 *
 * @param  array<string, mixed>  $object
 */
function finProtectorCheckJsonClosing(array $object): string
{
    if ($object['findings'] === [] && $object['skipped'] === []) {
        return 'Nothing found.';
    }

    $counted = static fn (int $count, string $word): string => $count.' '.$word.($count === 1 ? '' : 's');

    return $counted($object['errors'], 'error').', '.$counted($object['warnings'], 'warning').', '.$counted($object['notes'], 'note').'.'
        .($object['accepted'] > 0 ? " {$object['accepted']} accepted." : '')
        .($object['skipped'] === [] ? '' : ' Row checks skipped.');
}

it('prints one object on one line and nothing else', function (): void {
    EveryFinding::make();

    [, $object, $printed] = finProtectorCheckJsonRun();

    expect($object)->toBeArray()
        ->and($printed)->toStartWith('{')
        ->toEndWith('}'.PHP_EOL)
        ->and(preg_match_all('/\R/', $printed))->toBe(1);
});

it('has the keys a reader may count on, in one order', function (): void {
    EveryFinding::make();

    [, $object] = finProtectorCheckJsonRun();

    expect(array_keys($object))->toBe(['version', 'errors', 'warnings', 'notes', 'accepted', 'skipped', 'findings'])
        ->and($object['version'])->toBe(1)
        ->and($object['errors'])->toBeInt()
        ->and($object['warnings'])->toBeInt()
        ->and($object['notes'])->toBeInt()
        ->and($object['accepted'])->toBeInt()
        ->and($object['skipped'])->toBe([])
        ->and($object['findings'])->toBeList()->not->toBe([]);

    foreach ($object['findings'] as $finding) {
        expect(array_keys($finding))->toBe(['level', 'type', 'subject', 'guard', 'file', 'text', 'way_out', 'accepted', 'count'])
            ->and($finding['level'])->toBeIn(['error', 'warning', 'note'])
            ->and($finding['accepted'])->toBeBool();
    }
});

it('holds each finding on its own, in the order of the lines', function (): void {
    $host = EveryFinding::make();
    $result = app(Checker::class)->result();

    [, $object] = finProtectorCheckJsonRun();

    expect($object['findings'])->toBe(array_map(finProtectorCheckJsonFinding(...), $result->findings));

    // What the host was given to find, so the checker is not the only witness.
    $worse = array_values(array_filter($object['findings'], static fn (array $finding): bool => $finding['level'] !== 'note'));
    $notes = array_filter($object['findings'], static fn (array $finding): bool => $finding['level'] === 'note');

    expect(array_map(static fn (array $finding): array => [$finding['level'], $finding['type'], $finding['subject'], $finding['guard']], $worse))
        ->toBe(array_map(static fn (array $expected): array => [$expected['type']->level()->value, $expected['type']->value, $expected['subject'], $expected['guard']], $host->expected()))
        ->and(array_count_values(array_column($notes, 'type')))->toEqual($host->expectedNotes());
});

it('gives the numbers of the closing line, where the notes are counted by kind', function (): void {
    $host = EveryFinding::make();

    [, $object] = finProtectorCheckJsonRun();
    $closing = finProtectorCheckJsonClosing($object);

    foreach ([[], ['-v' => true]] as $parameters) {
        $lines = finProtectorCheck($parameters)[1];

        expect(end($lines))->toBe($closing);
    }

    $notes = array_filter($object['findings'], static fn (array $finding): bool => $finding['level'] === 'note');

    expect($object['notes'])->toBe(count($host->expectedNotes()))
        ->and($notes)->toHaveCount(array_sum($host->expectedNotes()))
        ->and(count($notes))->toBeGreaterThan($object['notes']);
});

it('prints the same with -v', function (): void {
    EveryFinding::make();

    expect(finProtectorCheckJsonRun(['-v' => true]))->toBe(finProtectorCheckJsonRun());
});

it('has null where a finding has no guard or no file, and an empty string where nothing settles it', function (): void {
    $host = EveryFinding::make();

    [, $object] = finProtectorCheckJsonRun();
    $first = static fn (CheckType $type): array => array_values(array_filter($object['findings'], static fn (array $finding): bool => $finding['type'] === $type->value))[0];

    expect($first(CheckType::SameKey))->toMatchArray(['subject' => $host->names['postView'], 'guard' => null, 'file' => null])
        ->and($first(CheckType::NoRow)['guard'])->toBe('web')
        ->and($first(CheckType::AnswersYes)['file'])->toBe($host->names['pagePolicyFile'])
        ->and($first(CheckType::UnheldKey)['way_out'])->toBe('');
});

it('keeps an accepted finding in its place, flagged, and counts it once', function (): void {
    $host = EveryFinding::make();
    [, $before] = finProtectorCheckJsonRun();

    config()->set('fin-protector.check.accept', [CheckType::NoPolicy->value => [$host->names['tag']]]);
    finProtectorNewProcess($host->tree);

    [, $after] = finProtectorCheckJsonRun();

    $place = array_search($host->names['tag'], array_column($before['findings'], 'subject'), true);
    $expected = $before['findings'];
    $expected[$place]['accepted'] = true;

    expect($place)->toBeInt()
        ->and($before['findings'][$place])->toMatchArray(['type' => 'no-policy', 'accepted' => false])
        ->and($after['findings'])->toBe($expected)
        ->and([$before['errors'], $before['accepted']])->toBe([7, 0])
        ->and([$after['errors'], $after['accepted']])->toBe([6, 1])
        ->and([$after['warnings'], $after['notes']])->toBe([$before['warnings'], $before['notes']]);
});

it('names the skipped part once with its reason, and has no finding only the rows could show', function (): void {
    EveryFinding::make();
    finProtectorCheckJsonDropTables();
    $rowPlans = app(RowPlanner::class)->plan(null);

    [$exit, $object] = finProtectorCheckJsonRun();

    expect($rowPlans)->toHaveCount(2)
        ->and($exit)->toBe(1)
        ->and($object['skipped'])->toBe([['part' => 'rows', 'reason' => app(PlanLines::class)->whyNoRows($rowPlans[0])]])
        ->and($object['skipped'][0]['reason'])->toContain('the permission tables are missing')
        ->and($object['findings'])->not->toBe([])
        ->and(array_filter($object['findings'], static fn (array $finding): bool => CheckType::from($finding['type'])->needsRows()))->toBe([]);
});

it('has empty lists where nothing was found, and no sentence', function (): void {
    finProtectorCheckJsonHost();

    [$exit, , $printed] = finProtectorCheckJsonRun();

    expect($exit)->toBe(0)
        ->and($printed)->toBe('{"version":1,"errors":0,"warnings":0,"notes":0,"accepted":0,"skipped":[],"findings":[]}'.PHP_EOL);
});

it('ends with the code of the plain run, and counts what it counts: :dataset', function (array $with, bool $accepts, int $plain, int $strict): void {
    $open = finProtectorCheckJsonHost(...$with);
    config()->set('fin-protector.check.accept', $accepts ? [CheckType::NoPolicy->value => [$open]] : []);

    foreach ([[[], $plain], [['--strict' => true], $strict]] as [$parameters, $code]) {
        [$plainExit, $lines] = finProtectorCheck($parameters);
        [$exit, $object] = finProtectorCheckJsonRun($parameters);

        expect([$exit, $plainExit])->toBe([$code, $code])
            ->and(finProtectorCheckJsonClosing($object))->toBe(end($lines));
    }
})->with([
    'nothing found' => [[], false, 0, 0],
    'a warning that is not accepted' => [['row'], false, 0, 1],
    'an error that is not accepted' => [['open'], false, 1, 1],
    'an accepted error' => [['open'], true, 0, 0],
    'a skipped part' => [['tables'], false, 0, 1],
]);

it('hands over a class name, a path, an accent and a tag as they are', function (): void {
    $memo = finProtectorCheckJsonThrows("'the <error>mémos</error> in storage/memos are closed'");
    $result = app(Checker::class)->result();

    [, $object, $printed] = finProtectorCheckJsonRun();

    expect($printed)->toContain('the <error>mémos</error> in storage/memos are closed')
        ->and($object['findings'][0]['type'])->toBe('policy-not-made')
        ->and($object['findings'][0]['subject'])->toBe($memo)->toContain('\\')
        ->and($object['findings'][0]['text'])->toBe($result->findings[0]->text);
});

it('puts the replacement character where a message is no UTF-8', function (): void {
    finProtectorCheckJsonThrows('"the memos are \\xB1 closed"');

    expect(app(Checker::class)->result()->findings[0]->text)->toContain("the memos are \xB1 closed");

    [$exit, $object] = finProtectorCheckJsonRun();

    expect($exit)->toBe(1)
        ->and($object['findings'][0]['text'])->toContain("the memos are \u{FFFD} closed");
});

it('prints nothing with -q, and ends as it does without it', function (array $with, int $code): void {
    finProtectorCheckJsonHost(...$with);

    [$quiet, , $printed] = finProtectorCheck(['--json' => true, '-q' => true]);

    expect($printed)->toBe('')
        ->and([$quiet, finProtectorCheckJsonRun()[0]])->toBe([$code, $code]);
})->with(['an error found' => [['open'], 1], 'nothing found' => [[], 0]]);

it('takes --json with no value, and still no name', function (): void {
    $definition = Artisan::all()['fin-protector:check']->getDefinition();

    expect($definition->hasOption('json'))->toBeTrue()
        ->and($definition->getOption('json')->acceptValue())->toBeFalse()
        ->and($definition->getOption('json')->getDescription())->not->toBe('')
        ->and($definition->getArgumentCount())->toBe(0);
});

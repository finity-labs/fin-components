<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\StrictPage;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\RenamingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\ListWithTrait;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitPageResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Billing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Host;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\Models\Permission;

/**
 * What a run of the generator says of the pages and the widgets, in a dry run
 * beside the real one: the count on its last line, and the rows of
 * generate --rows. All of it is read from the app's classes and its config,
 * and a run writes neither, so the two have nothing to differ by.
 */

/**
 * One run of the generator in a new process: its exit code, its last line
 * where that counts what is open, and the keys it names a row for.
 *
 * @param  array<string, mixed>  $parameters
 *
 * @return array{0: int, 1: string|null, 2: list<string>}
 */
function finProtectorAccessRun(HostTree $tree, array $parameters): array
{
    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate([...$parameters, '-v' => true]);
    $open = $keys = [];

    foreach ($lines as $line) {
        if (preg_match('/^(?:Still open|A run would leave open): (\d+ errors?, \d+ warnings?)\./', $line, $count) === 1) {
            $open[] = $count[1];
        }

        if (preg_match('/^Row (\S+) (?:would be )?created on web$/', $line, $row) === 1) {
            $keys[] = $row[1];
        }
    }

    // The count is the last thing a run says, and it says it once.
    expect(count($open))->toBeLessThanOrEqual(1)
        ->and($open === [] || str_contains((string) end($lines), $open[0]))->toBeTrue();

    return [$exit, $open[0] ?? null, $keys];
}

/**
 * What a check finds, as type and subject, without what it says of rows and
 * without the note on each panel of the test base, which asks for no access
 * permission.
 *
 * @return array{0: int, 1: list<array{0: string, 1: string}>, 2: int}
 */
function finProtectorAccessSaid(HostTree $tree): array
{
    finProtectorNewProcess($tree);

    [$exit, , $printed] = finProtectorCheck(['--json' => true]);
    $object = json_decode($printed, true, flags: JSON_THROW_ON_ERROR);
    $findings = array_filter($object['findings'], static fn (array $finding): bool => ! in_array($finding['type'], ['no-row', 'unheld-key', 'panel-open'], true));

    return [$exit, array_values(array_map(static fn (array $finding): array => [$finding['type'], $finding['subject']], $findings)), $object['accepted']];
}

it('counts and lists in a dry run what the real run does: :dataset', function (Closure $host, array $said, ?string $open, array $rows, int $accepted = 0): void {
    Process::fake();

    $tree = $host();
    $before = finProtectorAccessSaid($tree);

    expect($before)->toBe([str_contains((string) $open, '1 error') ? 1 : 0, $said, $accepted]);

    $dry = finProtectorAccessRun($tree, ['--dry-run' => true]);
    $dryRows = finProtectorAccessRun($tree, ['--rows' => true, '--dry-run' => true]);

    expect(Permission::query()->count())->toBe(0);

    $real = finProtectorAccessRun($tree, []);

    expect($dry)->toBe([0, $open, $rows])
        ->and($real)->toBe($dry)
        ->and(finProtectorAccessSaid($tree))->toBe($before);

    // The rows once more, by the run that makes nothing else. It counts nothing, dry or real.
    DB::table('permissions')->delete();

    $realRows = finProtectorAccessRun($tree, ['--rows' => true]);

    expect($dryRows)->toBe([0, null, $rows])
        ->and($realRows)->toBe($dryRows)
        ->and(Permission::query()->orderBy('name')->pluck('name')->all())->toBe($rows)
        ->and(finProtectorAccessSaid($tree))->toBe($before);

    // Nothing was written to the app, so no fresh process was asked about it.
    Process::assertNothingRan();
})->with([
    'a listed page nothing checks' => [
        fn () => Host::make(desk: [Pages\ListedOpen::class]),
        [['not-enforced', Pages\ListedOpen::class]],
        '0 errors, 1 warning',
        ['listed-open.view'],
    ],
    'the trait, and it is asked' => [
        fn () => Host::make(desk: [Pages\AsksIt::class, Pages\Closed::class]),
        [],
        null,
        ['asks-it.view', 'closed.view'],
    ],
    'the trait, hidden by a method of the page\'s own' => [
        fn () => Host::make(desk: [Pages\Forgot::class]),
        [['trait-not-called', Pages\Forgot::class]],
        '0 errors, 1 warning',
        ['forgot.view'],
    ],
    'the trait on a resource\'s page' => [
        fn () => Host::make(desk: [TraitPageResource::class]),
        [['misplaced-trait', ListWithTrait::class]],
        '0 errors, 1 warning',
        // The resource's own row, and none for the trait.
        ['thing.viewAny'],
    ],
    'left out by its name' => [
        fn () => Host::make(desk: [Pages\LeftOut::class], config: ['exclude' => [Pages\LeftOut::class]]),
        [['no-box', Pages\LeftOut::class]],
        '0 errors, 1 warning',
        [],
    ],
    'only on a panel that is left out' => [
        fn () => Host::make(counter: [Pages\OnCounter::class], config: ['exclude_panels' => ['counter']]),
        [['no-box', Pages\OnCounter::class]],
        '0 errors, 1 warning',
        [],
    ],
    'a key a discovery class changed' => [
        fn () => Host::make(desk: [StrictPage::class], config: ['resolvers.discovery' => RenamingDiscovery::class]),
        [['no-box', StrictPage::class]],
        '0 errors, 1 warning',
        // The editor's key, and not the one the trait asks for.
        ['view_strict_page'],
    ],
    'a page without a box, with another page\'s key' => [
        fn () => Host::make(desk: [Pages\Settings::class, Billing\Pages\Settings::class], config: ['exclude' => [Billing\Pages\Settings::class]]),
        [['same-key', 'settings.view']],
        '1 error, 0 warnings',
        ['settings.view'],
    ],
    'an open page in a closed cluster' => [
        fn () => Host::make(desk: [Pages\Hub::class, Pages\InHub::class]),
        [['open-in-cluster', Pages\InHub::class]],
        '0 errors, 1 warning',
        ['hub.view'],
    ],
    'a check of its own' => [
        fn () => Host::make(desk: [Pages\ListedRule::class]),
        [['own-check', Pages\ListedRule::class]],
        null,
        ['listed-rule.view'],
    ],
    'accepted in the config' => [
        fn () => Host::make(desk: [Pages\ListedOpen::class], config: ['check.accept' => ['not-enforced' => [Pages\ListedOpen::class]]]),
        [['not-enforced', Pages\ListedOpen::class]],
        null,
        ['listed-open.view'],
        1,
    ],
]);

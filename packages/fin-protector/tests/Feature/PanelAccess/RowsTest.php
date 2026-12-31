<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\PanelRegistry;
use FinityLabs\FinProtector\Facades\FinProtector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\Models\Permission;

/**
 * The rows fin-protector:generate --rows makes for the panels' access
 * permissions, in every state of a panel, and that a dry run names what the
 * real run then does. Four panels: admin, staff and front on web, back-desk
 * on backoffice.
 */
beforeEach(function (): void {
    Process::fake();
});

/**
 * One run with --rows and -v: what it says of the keys that open a panel,
 * as [word, key, guard], in the order printed. A dry run's "would be
 * created" is read as "created", so the two runs can be compared.
 *
 * @param  list<string>  $keys  the access keys of the test
 *
 * @return list<array{0: string, 1: string, 2: string}>
 */
function finProtectorPanelRowLines(array $keys, bool $isDry): array
{
    FinProtector::forget();

    [$exit, $lines] = finProtectorGenerate(['--rows' => true, '-v' => true, ...($isDry ? ['--dry-run' => true] : [])]);

    expect($exit)->toBe(0);

    $said = [];

    foreach ($lines as $line) {
        if (preg_match('/^(Row|Refused|Twin) (.+?) (?:would be )?(created|no row) on (\S+?)(?::.*)?$/', $line, $found) !== 1) {
            continue;
        }

        if (in_array($found[2], $keys, true)) {
            $said[] = [$found[1] === 'Row' ? 'created' : strtolower($found[1]), $found[2], $found[4]];
        }
    }

    return $said;
}

/**
 * The rows of the keys in the table, as "key@guard", sorted.
 *
 * @param  list<string>  $keys
 *
 * @return list<string>
 */
function finProtectorPanelRowsStored(array $keys): array
{
    $rows = DB::table('permissions')->whereIn('name', $keys)->get(['name', 'guard_name'])
        ->map(static fn (object $row): string => $row->name.'@'.$row->guard_name)->all();

    sort($rows);

    return $rows;
}

it('names in a dry run the rows the real run then creates, and creates none itself: :dataset', function (Closure $state, array $keys, array $created): void {
    $state();

    $before = finProtectorPanelRowsStored($keys);
    $dry = finProtectorPanelRowLines($keys, isDry: true);

    // The dry run wrote nothing.
    expect(finProtectorPanelRowsStored($keys))->toBe($before);

    $real = finProtectorPanelRowLines($keys, isDry: false);
    $stored = array_map(static fn (array $row): string => $row[1].'@'.$row[2], array_filter($real, static fn (array $row): bool => $row[0] === 'created'));
    sort($stored);

    expect($dry)->toBe($real)
        ->and($real)->toBe($created)
        ->and(array_values(array_diff(finProtectorPanelRowsStored($keys), $before)))->toBe($stored)
        // A second run has none of them left to create.
        ->and(array_filter(finProtectorPanelRowLines($keys, isDry: false), static fn (array $row): bool => $row[0] === 'created'))->toBe([]);
})->with([
    'four panels with built keys' => [
        fn () => null,
        ['admin-panel.access', 'staff-panel.access', 'front-panel.access', 'back-desk-panel.access'],
        [['created', 'admin-panel.access', 'web'], ['created', 'front-panel.access', 'web'], ['created', 'staff-panel.access', 'web'], ['created', 'back-desk-panel.access', 'backoffice']],
    ],
    'a panel set to false and one under exclude_panels get no row' => [
        function (): void {
            config()->set('fin-protector.panels', ['front' => ['access' => false]]);
            config()->set('fin-protector.exclude_panels', ['staff']);
        },
        ['admin-panel.access', 'staff-panel.access', 'front-panel.access', 'back-desk-panel.access'],
        [['created', 'admin-panel.access', 'web'], ['created', 'back-desk-panel.access', 'backoffice']],
    ],
    'false by the plugin gets no row' => [
        fn () => test()->frontOption(false),
        ['admin-panel.access', 'front-panel.access'],
        [['created', 'admin-panel.access', 'web']],
    ],
    'pinned keys, stored as written, each on its panel\'s guard' => [
        fn () => config()->set('fin-protector.panels', ['front' => ['access' => 'View:FrontPanel'], 'back-desk' => ['access' => 'Open Back Desk']]),
        ['View:FrontPanel', 'Open Back Desk', 'front-panel.access', 'back-desk-panel.access'],
        [['created', 'View:FrontPanel', 'web'], ['created', 'Open Back Desk', 'backoffice']],
    ],
    'a key pinned by the plugin over the config\'s' => [
        function (): void {
            config()->set('fin-protector.panels', ['front' => ['access' => 'by-config']]);
            test()->frontOption('by-option');
        },
        ['by-option', 'by-config', 'front-panel.access'],
        [['created', 'by-option', 'web']],
    ],
    'two panels pinned to one key get one row' => [
        fn () => config()->set('fin-protector.panels', ['front' => ['access' => 'open-office'], 'staff' => ['access' => 'open-office']]),
        ['open-office', 'front-panel.access', 'staff-panel.access'],
        [['created', 'open-office', 'web']],
    ],
    'one key on two guards gets a row on each' => [
        fn () => config()->set('fin-protector.panels', ['front' => ['access' => 'open-office'], 'back-desk' => ['access' => 'open-office']]),
        ['open-office'],
        [['created', 'open-office', 'web'], ['created', 'open-office', 'backoffice']],
    ],
    'a key of digits gets no row and no line, a key with a pipe is refused' => [
        fn () => config()->set('fin-protector.panels', ['front' => ['access' => '123'], 'staff' => ['access' => 'a|panel']]),
        ['123', 'a|panel', 'front-panel.access', 'staff-panel.access', 'Filament\Panel::front::access'],
        [['refused', 'a|panel', 'web']],
    ],
    'the row is there already' => [
        fn () => Permission::create(['name' => 'front-panel.access', 'guard_name' => 'web']),
        ['front-panel.access', 'back-desk-panel.access'],
        [['created', 'back-desk-panel.access', 'backoffice']],
    ],
    'the row is there on the other guard only' => [
        fn () => Permission::create(['name' => 'front-panel.access', 'guard_name' => 'backoffice']),
        ['front-panel.access'],
        [['created', 'front-panel.access', 'web']],
    ],
    'a custom entry names the built key too: one row on the panel\'s guard, and the entry\'s row on the other guard as before' => [
        fn () => config()->set('fin-protector.custom', ['front-panel.access' => ['label' => 'Open the front']]),
        ['front-panel.access'],
        [['created', 'front-panel.access', 'web'], ['created', 'front-panel.access', 'backoffice']],
    ],
]);

it('gives the row of a panel registered later from the next reading on', function (): void {
    app(PanelRegistry::class)->register(Panel::make()->id('late')->path('late'));

    expect(Filament::getPanel('late')->getAuthGuard())->toBe('web')
        ->and(finProtectorPanelRowLines(['late-panel.access'], isDry: true))->toBe([['created', 'late-panel.access', 'web']]);
});

it('says what a dry run cannot know: a row another process creates in between is not created twice', function (): void {
    $dry = finProtectorPanelRowLines(['front-panel.access'], isDry: true);

    Permission::create(['name' => 'front-panel.access', 'guard_name' => 'web']);

    expect($dry)->toBe([['created', 'front-panel.access', 'web']])
        ->and(finProtectorPanelRowLines(['front-panel.access'], isDry: false))->toBe([])
        ->and(Permission::where('name', 'front-panel.access')->where('guard_name', 'web')->count())->toBe(1);
});

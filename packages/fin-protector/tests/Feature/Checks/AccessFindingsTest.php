<?php

declare(strict_types=1);

use Acme\Audit\Pages\Timeline;
use Acme\Audit\Widgets\EntryCount;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Checks\AccessReading;
use FinityLabs\FinProtector\Registry\AccessInspector;
use FinityLabs\FinProtector\Registry\PanelContext;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\OddWidgets;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ThrowingPages;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ThrowingSort;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\ClosedProfile;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\ClosedTenantProfile;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\ClosedTenantRegistration;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\StrictPage;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\RenamingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\ListWithTrait;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\ThingsResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitPageResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\AddingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Archive;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Billing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Host;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\TakingOutDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Widgets;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\ResourceStats;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\CallbackPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\PanelNamingKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\RegistrationKeys;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * What the check says of the pages and the widgets: whose permission nothing
 * asks for, and where the RequiresPermission trait cannot do its work. The
 * texts and the ways out are written out here, because both are printed and
 * stand in the JSON.
 */

/** The ways out that more than one finding has. */
const FIN_PROTECTOR_ACCESS_ADD = 'add the RequiresPermission trait';
const FIN_PROTECTOR_ACCESS_NOT_EXCLUDED = 'take the class out of exclude in config/fin-protector.php, or take the trait off';
const FIN_PROTECTOR_ACCESS_NOT_SKIPPED = 'take the panel out of exclude_panels in config/fin-protector.php, or take the trait off';
const FIN_PROTECTOR_ACCESS_LIST_IT = 'list the key under custom in config/fin-protector.php, or take the trait off';
const FIN_PROTECTOR_ACCESS_PIN_ONE = 'pin a key of its own on one of them, with key: or keys: on its attribute or under overrides in the config';

/**
 * One check, with every key's row in place: its exit code, its counts, and
 * what it found, each as [type, subject, text, way out] in the order of
 * type and subject. Left out are the two notes on rows: the keys no role
 * holds, and the rows an earlier check in the test left behind. Left out
 * too is the note on each panel of the test base, which asks for no access
 * permission: the counts below still have it.
 *
 * @param  array<string, mixed>  $parameters
 *
 * @return array{exit: int, errors: int, warnings: int, notes: int, accepted: int, found: list<array{0: string, 1: string, 2: string, 3: string}>}
 */
function finProtectorAccessCheck(array $parameters = []): array
{
    app(PermissionRegistry::class)->forget();
    finProtectorRowsInPlace();

    [$exit, , $printed] = finProtectorCheck(['--json' => true, ...$parameters]);
    $object = json_decode($printed, true, flags: JSON_THROW_ON_ERROR);
    $found = [];

    foreach ($object['findings'] as $finding) {
        if (! in_array($finding['type'], ['unheld-key', 'undeclared-row', 'panel-open'], true)) {
            $found[] = [$finding['type'], $finding['subject'], $finding['text'], $finding['way_out']];
        }
    }

    sort($found);

    return ['exit' => $exit, ...array_intersect_key($object, ['errors' => 0, 'warnings' => 0, 'notes' => 0, 'accepted' => 0]), 'found' => $found];
}

/**
 * What a check of the host found and nothing else.
 *
 * @return list<array{0: string, 1: string, 2: string, 3: string}>
 */
function finProtectorAccessFound(): array
{
    return finProtectorAccessCheck()['found'];
}

/**
 * The finding of a class with the trait whose key has no box.
 *
 * @return array{0: string, 1: string, 2: string, 3: string}
 */
function finProtectorAccessNoBox(string $class, string $key, string $wayOut = FIN_PROTECTOR_ACCESS_NOT_EXCLUDED): array
{
    return ['no-box', $class, "its RequiresPermission trait asks for {$key}, and the editor has no box for it, so no role can be given it there", $wayOut];
}

/**
 * The finding of a key that opens more than one class.
 *
 * @param  list<string>  $sources
 *
 * @return array{0: string, 1: string, 2: string, 3: string}
 */
function finProtectorAccessSameKey(string $key, array $sources): array
{
    $isCustom = array_filter($sources, static fn (string $source): bool => $source === 'config' || str_starts_with($source, 'plugin:')) !== [];

    return ['same-key', $key, 'built by '.count($sources).' sources: '.implode(', ', $sources), FIN_PROTECTOR_ACCESS_PIN_ONE.($isCustom ? ', or rename the custom key' : '')];
}

/**
 * The finding of the page that is open in a closed cluster.
 *
 * @return array{0: string, 1: string, 2: string, 3: string}
 */
function finProtectorAccessInHub(): array
{
    return ['open-in-cluster', Pages\InHub::class, 'it is in '.Pages\Hub::class.', which the RequiresPermission trait closes, and nothing closes the page itself', 'add the RequiresPermission trait to the page too, or accept the finding'];
}

it('says of every page and widget what its permission is worth, once for a class on two panels', function (): void {
    Host::every();

    $check = finProtectorAccessCheck();
    $expected = [
        // Listed, and nothing asks. A page and a widget are open to other people.
        ['not-enforced', Pages\ListedOpen::class, 'nothing checks listed-open.view, so it is open to every panel user', FIN_PROTECTOR_ACCESS_ADD],
        ['not-enforced', Pages\InHubListed::class, 'nothing checks in-hub-listed.view, so it is open to every panel user', FIN_PROTECTOR_ACCESS_ADD],
        ['not-enforced', Widgets\ListedStats::class, 'nothing checks listed-stats.view, so everyone who opens a page with it sees it', FIN_PROTECTOR_ACCESS_ADD],
        ['not-enforced', Widgets\StatsWithAccess::class, 'nothing checks stats-with-access.view, so everyone who opens a page with it sees it', FIN_PROTECTOR_ACCESS_ADD],
        // A method that says yes to everybody. One of a parent's is no reason to touch the parent: the trait asks it too.
        ['not-enforced', Pages\ListedYes::class, 'canAccess() answers yes to everyone and does not check listed-yes.view, so it is open to every panel user', 'take its canAccess() out and add the RequiresPermission trait'],
        ['not-enforced', Pages\InheritsYes::class, 'canAccess() answers yes to everyone and does not check inherits-yes.view, so it is open to every panel user', FIN_PROTECTOR_ACCESS_ADD],
        ['not-enforced', Widgets\YesStats::class, 'canView() answers yes to everyone and does not check yes-stats.view, so everyone who opens a page with it sees it', 'take its canView() out and add the RequiresPermission trait'],
        // A package's.
        ['not-enforced', Timeline::class, 'nothing checks audit.timeline.view, so it is open to every panel user', 'put a page of your own in its place, which extends it and has the RequiresPermission trait, or accept the finding'],
        ['not-enforced', EntryCount::class, 'nothing checks audit.entry-count.view, so everyone who opens a page with it sees it', 'put a widget of your own in its place, which extends it and has the RequiresPermission trait, or accept the finding'],
        // The trait is there and nothing asks it, listed or left out.
        ['trait-not-called', Pages\Forgot::class, 'its canAccess() stands in place of the RequiresPermission trait\'s and does not ask it, so nothing checks forgot.view', 'call static::hasPermission() in it'],
        ['trait-not-called', Pages\LeftOutForgot::class, 'its canAccess() stands in place of the RequiresPermission trait\'s and does not ask it, so nothing checks left-out-forgot.view', 'call static::hasPermission() in it'],
        // The trait where no box is for the class itself.
        ['misplaced-trait', TraitResource::class, 'the RequiresPermission trait is for a page or a widget and has no box here, so only a super admin gets in', 'take the trait off and add the ability on the resource'],
        ['misplaced-trait', ListWithTrait::class, 'the RequiresPermission trait is for a page or a widget and has no box here, so only a super admin gets in', 'take the trait off and add the ability on '.TraitPageResource::class],
        // The trait asks for a key no role can be given.
        finProtectorAccessNoBox(Pages\LeftOut::class, 'left-out.view'),
        finProtectorAccessNoBox(Pages\LeftOutForgot::class, 'left-out-forgot.view'),
        finProtectorAccessNoBox(ClosedProfile::class, 'closed-profile.view', FIN_PROTECTOR_ACCESS_LIST_IT),
        // Open, in a cluster that is closed.
        finProtectorAccessInHub(),
        // The notes, which have no way out.
        ['own-check', Pages\ListedRule::class, 'its canAccess() does not check listed-rule.view', ''],
        ['own-check', Widgets\RuleStats::class, 'its canView() does not check rule-stats.view', ''],
        // The registry's own line on a key that is refused. The trait on that page adds none.
        ['unsafe-key', Pages\DigitKey::class, 'the key of view, 2024, is made of digits only, so it gets no row', 'pin a key with key: or keys: on the attribute, or under overrides in config/fin-protector.php'],
    ];

    sort($expected);

    // Everything the check found stands above: what is not named there got no line.
    expect($check['found'])->toBe($expected)
        // With these alone a plain run passes and a strict one does not. The notes are one kind here, beside the one on the keys nobody holds and the one on the two panels that ask for no access permission.
        ->and([$check['exit'], $check['errors'], $check['warnings'], $check['notes'], $check['accepted']])->toBe([0, 0, 18, 3, 0])
        ->and(finProtectorAccessCheck(['--strict' => true])['exit'])->toBe(1);
});

it('prints a warning on a line of its own, and the notes on one line, or on one each with -v', function (): void {
    Host::make(desk: [Pages\ListedOpen::class, Pages\ListedRule::class, Widgets\RuleStats::class], counter: [Pages\ListedRule::class]);
    finProtectorRowsInPlace();

    $plain = finProtectorCheck()[1];
    $verbose = finProtectorCheck(['-v' => true])[1];
    $warning = 'Warning '.Pages\ListedOpen::class.' nothing checks listed-open.view, so it is open to every panel user: add the RequiresPermission trait';
    $rules = [
        'Note '.Pages\ListedRule::class.' its canAccess() does not check listed-rule.view',
        'Note '.Widgets\RuleStats::class.' its canView() does not check rule-stats.view',
    ];

    expect($plain)->toContain($warning)
        ->toContain('Note 2 pages and widgets with a check of their own that does not name their key')
        ->toContain('Note 2 panels that ask for no access permission')
        ->toContain('0 errors, 1 warning, 3 notes.')
        ->and(array_intersect($plain, $rules))->toBe([])
        ->and($verbose)->toContain($warning, ...$rules);

    // One of them alone.
    config()->set('fin-protector.exclude', [Pages\ListedRule::class]);
    app(PermissionRegistry::class)->forget();

    expect(finProtectorCheck()[1])->toContain('Note 1 page or widget with a check of its own that does not name its key');
});

it('names both keys of a class whose key differs by panel, in one finding', function (): void {
    Host::make(
        desk: [Pages\ListedOpen::class, Pages\ListedRule::class, Pages\Forgot::class],
        counter: [Pages\ListedOpen::class, Pages\ListedRule::class, Pages\Forgot::class],
        config: ['resolvers.keys' => PanelNamingKeys::class],
    );

    expect(finProtectorAccessFound())->toBe([
        ['not-enforced', Pages\ListedOpen::class, 'nothing checks desk/desk/ListedOpen/view, counter/counter/ListedOpen/view, so it is open to every panel user', FIN_PROTECTOR_ACCESS_ADD],
        ['own-check', Pages\ListedRule::class, 'its canAccess() does not check desk/desk/ListedRule/view, counter/counter/ListedRule/view', ''],
        ['trait-not-called', Pages\Forgot::class, 'its canAccess() stands in place of the RequiresPermission trait\'s and does not ask it, so nothing checks desk/desk/Forgot/view, counter/counter/Forgot/view', 'call static::hasPermission() in it'],
    ]);
});

it('says that nothing asks the trait on a resource\'s page too, where it would close the page to everyone', function (): void {
    Host::make(desk: [States\Resources\ForgetsResource::class]);

    // The second line alone would tell its reader that the page is closed.
    expect(finProtectorAccessFound())->toBe([
        ['misplaced-trait', States\Resources\ListForgets::class, 'the RequiresPermission trait is for a page or a widget and has no box here, so only a super admin gets in', 'take the trait off and add the ability on '.States\Resources\ForgetsResource::class],
        ['trait-not-called', States\Resources\ListForgets::class, 'its canAccess() stands in place of the RequiresPermission trait\'s and does not ask it, so nothing checks its permission', 'call static::hasPermission() in it'],
    ]);
});

it('says "its permission" where the key can be none, which the registry tells', function (): void {
    $digits = ['keys' => ['view' => '2024']];
    Host::make(desk: [Pages\ListedOpen::class, Pages\ListedRule::class, Pages\Forgot::class], config: ['overrides' => [Pages\ListedOpen::class => $digits, Pages\ListedRule::class => $digits, Pages\Forgot::class => $digits]]);

    expect(array_values(array_filter(finProtectorAccessFound(), static fn (array $finding): bool => $finding[0] !== 'unsafe-key')))->toBe([
        ['not-enforced', Pages\ListedOpen::class, 'nothing checks its permission, so it is open to every panel user', FIN_PROTECTOR_ACCESS_ADD],
        ['own-check', Pages\ListedRule::class, 'its canAccess() does not check its permission', ''],
        ['trait-not-called', Pages\Forgot::class, 'its canAccess() stands in place of the RequiresPermission trait\'s and does not ask it, so nothing checks its permission', 'call static::hasPermission() in it'],
    ]);
});

it('says of a class with the trait that its key has no box, and what gives it one: :dataset', function (Closure $host, array $found, string $custom): void {
    $host();

    expect(finProtectorAccessFound())->toBe($found);

    // With the key listed under custom, which is a way out of each of them, nothing is missing.
    config()->set('fin-protector.custom', array_fill_keys(explode(' ', $custom), ['label' => 'Listed by hand']));

    expect(finProtectorAccessFound())->toBe(array_values(array_filter($found, static fn (array $finding): bool => $finding[0] !== 'no-box')));
})->with([
    'left out by its name' => [
        fn () => Host::make(desk: [Pages\LeftOut::class], counter: [Pages\LeftOut::class], config: ['exclude' => [Pages\LeftOut::class]]),
        [finProtectorAccessNoBox(Pages\LeftOut::class, 'left-out.view')],
        'left-out.view',
    ],
    'left out by its name, and on the panel as a configuration' => [
        function (): void {
            Filament::getPanel('desk')->pages([Pages\Monthly::make('monthly')]);
            Host::make(config: ['exclude' => [Pages\Monthly::class]]);
        },
        [finProtectorAccessNoBox(Pages\Monthly::class, 'monthly.view')],
        'monthly.view',
    ],
    'only on a panel that is left out' => [
        fn () => Host::make(desk: [Pages\Closed::class], counter: [Pages\Closed::class, Pages\OnCounter::class], config: ['exclude_panels' => ['counter']]),
        [finProtectorAccessNoBox(Pages\OnCounter::class, 'on-counter.view', FIN_PROTECTOR_ACCESS_NOT_SKIPPED)],
        'on-counter.view',
    ],
    'left out by its name, on a panel that is left out' => [
        fn () => Host::make(counter: [Pages\OnCounter::class], config: ['exclude' => [Pages\OnCounter::class], 'exclude_panels' => ['counter']]),
        [finProtectorAccessNoBox(Pages\OnCounter::class, 'on-counter.view'), ['unmatched-config-entry', Pages\OnCounter::class, 'the entry under exclude in config/fin-protector.php matches nothing', 'remove the entry, or correct the name']],
        'on-counter.view',
    ],
    'a profile page' => [
        function (): void {
            Filament::getPanel('desk')->profile(ClosedProfile::class);
            Host::make();
        },
        [finProtectorAccessNoBox(ClosedProfile::class, 'closed-profile.view', FIN_PROTECTOR_ACCESS_LIST_IT)],
        'closed-profile.view',
    ],
    'the two pages of a tenant' => [
        function (): void {
            Filament::getPanel('desk')->tenantProfile(ClosedTenantProfile::class)->tenantRegistration(ClosedTenantRegistration::class);
            Host::make();
        },
        [
            finProtectorAccessNoBox(ClosedTenantProfile::class, 'closed-tenant-profile.view', FIN_PROTECTOR_ACCESS_LIST_IT),
            finProtectorAccessNoBox(ClosedTenantRegistration::class, 'closed-tenant-registration.view', FIN_PROTECTOR_ACCESS_LIST_IT),
        ],
        'closed-tenant-profile.view closed-tenant-registration.view',
    ],
    'a widget of a resource that is left out' => [
        fn () => Host::make(desk: [ThingsResource::class], config: ['exclude' => [ThingsResource::class], 'overrides' => []]),
        [finProtectorAccessNoBox(ResourceStats::class, 'resource-stats.view', FIN_PROTECTOR_ACCESS_LIST_IT)],
        'resource-stats.view',
    ],
    'an added ability a discovery class took out of a listed page' => [
        fn () => Host::make(desk: [Billing\Pages\Exporting::class], config: ['resolvers.discovery' => TakingOutDiscovery::class]),
        [finProtectorAccessNoBox(Billing\Pages\Exporting::class, 'exporting.export', FIN_PROTECTOR_ACCESS_LIST_IT)],
        'exporting.export',
    ],
    'each ability of a page that is left out' => [
        fn () => Host::make(desk: [Pages\Exporting::class], config: ['exclude' => [Pages\Exporting::class]]),
        [finProtectorAccessNoBox(Pages\Exporting::class, 'exporting.export'), finProtectorAccessNoBox(Pages\Exporting::class, 'exporting.view')],
        'exporting.view exporting.export',
    ],
]);

it('says it of a listed class on the panel that is left out, where its key is another one', function (): void {
    Host::make(desk: [Pages\Closed::class], counter: [Pages\Closed::class], config: ['exclude_panels' => ['counter'], 'resolvers.keys' => PanelNamingKeys::class]);

    expect(finProtectorAccessFound())->toBe([finProtectorAccessNoBox(Pages\Closed::class, 'counter/counter/Closed/view', FIN_PROTECTOR_ACCESS_NOT_SKIPPED)]);
});

it('names both keys where the trait asks for another one than the editor shows: :dataset', function (Closure $host, array $keys, ?array $pinned): void {
    $host();

    $finding = static fn (string $class, string $asked, string $shown): array => ['no-box', $class, "its RequiresPermission trait asks for {$asked}, and the editor shows {$shown}", "pin {$shown} with keys: on its attribute or under overrides in config/fin-protector.php"];
    $expected = array_map(static fn (string $class, array $pair): array => $finding($class, ...$pair), array_keys($keys), $keys);

    expect(finProtectorAccessFound())->toBe($expected);

    // The other box stays where the key is listed by hand, so that is no way out.
    config()->set('fin-protector.custom', array_fill_keys(array_column($keys, 0), ['label' => 'Listed by hand']));

    expect(finProtectorAccessFound())->toBe($expected);

    if ($pinned !== null) {
        config()->set('fin-protector.custom', []);
        config()->set('fin-protector.overrides', array_map(static fn (array $pair): array => ['keys' => ['view' => $pair[1]]], $keys));

        expect(finProtectorAccessFound())->toBe($pinned);
    }
})->with([
    'a discovery class changed it' => [
        fn () => Host::make(desk: [StrictPage::class], config: ['resolvers.discovery' => RenamingDiscovery::class]),
        [StrictPage::class => ['strict-page.view', 'view_strict_page']],
        [],
    ],
    'a key builder reads how a class is registered' => [
        function (): void {
            Host::make(desk: [ThingsResource::class, Pages\Closed::class], config: ['resolvers.keys' => RegistrationKeys::class, 'overrides' => [ThingsResource::class => ['only' => ['viewAny'], 'keys' => ['viewAny' => 'thing.viewAny']]]]);
            Filament::getPanel('desk')->pages([Pages\Monthly::make('monthly')]);
        },
        [Pages\Monthly::class => ['plain/0/0/monthly.view', 'other/1/0/monthly.view'], ResourceStats::class => ['plain/0/0/resource-stats.view', 'other/0/1/resource-stats.view']],
        null,
    ],
]);

it('gives a key that opens two classes as an error where one of them has no box: :dataset', function (Closure $host, array $found): void {
    $host();

    $check = finProtectorAccessCheck();

    expect($check['found'])->toBe($found)
        ->and($check['exit'])->toBe(array_filter($found, static fn (array $finding): bool => $finding[0] === 'same-key') === [] ? 0 : 1);
})->with([
    'a listed page and one that is left out' => [
        fn () => Host::make(desk: [Pages\Settings::class, Billing\Pages\Settings::class], config: ['exclude' => [Billing\Pages\Settings::class]]),
        [finProtectorAccessSameKey('settings.view', [Pages\Settings::class, Billing\Pages\Settings::class])],
    ],
    'a listed page and one on a panel that is left out' => [
        fn () => Host::make(desk: [Pages\Settings::class], counter: [Billing\Pages\Settings::class], config: ['exclude_panels' => ['counter']]),
        [finProtectorAccessSameKey('settings.view', [Pages\Settings::class, Billing\Pages\Settings::class])],
    ],
    'two listed pages and one that is left out, in one finding' => [
        fn () => Host::make(desk: [Pages\Settings::class, Billing\Pages\Settings::class, Archive\Pages\Settings::class], config: ['exclude' => [Archive\Pages\Settings::class]]),
        [finProtectorAccessSameKey('settings.view', [Pages\Settings::class, Billing\Pages\Settings::class, Archive\Pages\Settings::class])],
    ],
    'two that are left out, and no box' => [
        fn () => Host::make(desk: [Archive\Pages\Settings::class, Billing\Pages\Settings::class], config: ['exclude' => [Archive\Pages\Settings::class, Billing\Pages\Settings::class]]),
        [
            finProtectorAccessNoBox(Archive\Pages\Settings::class, 'settings.view'),
            finProtectorAccessNoBox(Billing\Pages\Settings::class, 'settings.view'),
            finProtectorAccessSameKey('settings.view', [Archive\Pages\Settings::class, Billing\Pages\Settings::class]),
        ],
    ],
    'an added ability alone' => [
        fn () => Host::make(desk: [Pages\Exporting::class, Billing\Pages\Exporting::class], config: ['exclude' => [Billing\Pages\Exporting::class]]),
        [
            finProtectorAccessNoBox(Billing\Pages\Exporting::class, 'billing-exports.view'),
            finProtectorAccessSameKey('exporting.export', [Pages\Exporting::class, Billing\Pages\Exporting::class]),
        ],
    ],
    'an added ability a discovery class took out' => [
        fn () => Host::make(desk: [Pages\Exporting::class, Billing\Pages\Exporting::class], config: ['resolvers.discovery' => TakingOutDiscovery::class]),
        [finProtectorAccessSameKey('exporting.export', [Pages\Exporting::class, Billing\Pages\Exporting::class])],
    ],
    'the key of a resource, which goes by its model' => [
        fn () => Host::make(desk: [ThingsResource::class, Pages\Thing::class], config: ['exclude' => [Pages\Thing::class], 'overrides' => [ThingsResource::class => ['only' => ['viewAny'], 'add' => ['view'], 'keys' => ['view' => 'thing.view']]]]),
        [finProtectorAccessSameKey('thing.view', [Thing::class, Pages\Thing::class])],
    ],
    'the key is under custom too' => [
        fn () => Host::make(desk: [Pages\Settings::class, Billing\Pages\Settings::class], config: ['exclude' => [Billing\Pages\Settings::class], 'custom' => ['settings.view' => ['label' => 'Settings']]]),
        [finProtectorAccessSameKey('settings.view', [Pages\Settings::class, Billing\Pages\Settings::class, 'config'])],
    ],
    'two that are left out, and the key is under custom' => [
        fn () => Host::make(desk: [Archive\Pages\Settings::class, Billing\Pages\Settings::class], config: ['exclude' => [Archive\Pages\Settings::class, Billing\Pages\Settings::class], 'custom' => ['settings.view' => ['label' => 'Settings']]]),
        [finProtectorAccessSameKey('settings.view', [Archive\Pages\Settings::class, Billing\Pages\Settings::class, 'config'])],
    ],
    'one that is left out, with its key under custom and nobody else\'s: silent' => [
        fn () => Host::make(desk: [Billing\Pages\Settings::class], config: ['exclude' => [Billing\Pages\Settings::class], 'custom' => ['settings.view' => ['label' => 'Settings']]]),
        [],
    ],
    'the one that is left out has a key of its own: only that it has no box' => [
        fn () => Host::make(desk: [Pages\Settings::class, Billing\Pages\Settings::class], config: ['exclude' => [Billing\Pages\Settings::class], 'overrides' => [Billing\Pages\Settings::class => ['key' => 'billing-settings']]]),
        [finProtectorAccessNoBox(Billing\Pages\Settings::class, 'billing-settings.view')],
    ],
]);

it('counts a plugin\'s permission among what one tick opens, unless the app lists the key by hand', function (): void {
    Filament::getPanel('desk')->plugin(new CallbackPlugin('settings', static fn (): array => ['settings.view' => ['label' => 'Settings of the plugin']]));
    Host::make(desk: [Pages\Settings::class], config: ['exclude' => [Pages\Settings::class]]);

    expect(finProtectorAccessFound())->toBe([finProtectorAccessSameKey('settings.view', [Pages\Settings::class, 'plugin:settings'])]);

    config()->set('fin-protector.custom', ['settings.view' => ['label' => 'Settings']]);

    expect(finProtectorAccessFound())->toBe([]);
});

it('gives that error for a reason: a role with the box of the one page opens the other', function (): void {
    Host::make(desk: [Pages\Settings::class, Billing\Pages\Settings::class], config: ['exclude' => [Billing\Pages\Settings::class]]);

    $user = User::query()->create(['name' => 'Holder', 'email' => 'holder@example.test']);
    Permission::query()->create(['name' => 'settings.view', 'guard_name' => 'web']);
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('desk'));

    expect(Billing\Pages\Settings::canAccess())->toBeFalse();

    $user->givePermissionTo('settings.view');

    expect(Billing\Pages\Settings::canAccess())->toBeTrue();
});

it('names an open page in a closed cluster: :dataset', function (Closure $host, array $found): void {
    $host();

    expect(finProtectorAccessFound())->toBe($found);
})->with([
    'not listed' => [
        fn () => Host::make(desk: [Pages\Hub::class, Pages\InHub::class], counter: [Pages\Hub::class, Pages\InHub::class]),
        [finProtectorAccessInHub()],
    ],
    'listed: it has a finding of its own' => [
        fn () => Host::make(desk: [Pages\Hub::class, Pages\InHubListed::class]),
        [['not-enforced', Pages\InHubListed::class, 'nothing checks in-hub-listed.view, so it is open to every panel user', FIN_PROTECTOR_ACCESS_ADD]],
    ],
    'with the trait, or with a rule of its own' => [
        fn () => Host::make(desk: [Pages\Hub::class, Pages\InHubClosed::class, Pages\InHubRule::class]),
        [],
    ],
    'left out by its name' => [
        fn () => Host::make(desk: [Pages\Hub::class, Pages\InHub::class], config: ['exclude' => [Pages\InHub::class]]),
        [],
    ],
    'only on a panel that is left out' => [
        fn () => Host::make(desk: [Pages\Hub::class], counter: [Pages\Hub::class, Pages\InHub::class], config: ['exclude_panels' => ['counter']]),
        [],
    ],
    'in a cluster without the trait' => [
        fn () => Host::make(desk: [Pages\OpenHub::class, Pages\InOpenHub::class]),
        [],
    ],
    'in a cluster that is left out, and closes all the same' => [
        fn () => Host::make(desk: [Pages\Hub::class, Pages\InHub::class], config: ['exclude' => [Pages\Hub::class]]),
        [finProtectorAccessNoBox(Pages\Hub::class, 'hub.view'), finProtectorAccessInHub()],
    ],
]);

it('goes on where a page in a closed cluster cannot be read', function (): void {
    $tree = Host::make(desk: [Pages\Hub::class]);
    $class = $tree->root.'Filament\\Pages\\Encoded';
    $file = $tree->file('app/Filament/Pages/Encoded.php', "<?php\n\nnamespace {$tree->root}Filament\\Pages;\n\nclass Encoded extends \\Filament\\Pages\\Page\n{\n    protected static ?string \$cluster = \\".Pages\Hub::class."::class;\n\n    public static function canAccess(): bool\n    {\n        return auth()->id() === 1;\n    }\n}\n");

    // The class is loaded and its file is gone, as with a file the server can run and PHP cannot read as text.
    expect(class_exists($class))->toBeTrue();
    unlink($tree->path('app/Filament/Pages/Encoded.php'));

    expect(fn () => (new AccessInspector)->inspect($class, null))->toThrow(RuntimeException::class);

    Filament::getPanel('desk')->pages([$class, Pages\InHub::class]);

    // It has a method of its own, so nothing is known that would name it. The page after it is named all the same.
    expect(finProtectorAccessFound())->toBe([finProtectorAccessInHub()]);
});

it('takes each of them by its class in the accept list, and no note', function (): void {
    Host::every();

    $accept = [
        'not-enforced' => [Pages\ListedOpen::class, Pages\InHubListed::class, Widgets\ListedStats::class, Widgets\StatsWithAccess::class, Pages\ListedYes::class, Pages\InheritsYes::class, Widgets\YesStats::class, Timeline::class, EntryCount::class],
        'trait-not-called' => [Pages\Forgot::class, Pages\LeftOutForgot::class],
        'misplaced-trait' => [TraitResource::class, ListWithTrait::class],
        'no-box' => [Pages\LeftOut::class, Pages\LeftOutForgot::class, ClosedProfile::class],
        'open-in-cluster' => [Pages\InHub::class],
        'unsafe-key' => [Pages\DigitKey::class],
    ];

    config()->set('fin-protector.check.accept', $accept);

    $check = finProtectorAccessCheck(['--strict' => true]);

    expect([$check['exit'], $check['errors'], $check['warnings'], $check['notes'], $check['accepted']])->toBe([0, 0, 0, 3, 18]);

    // A class can have two findings, and each is accepted for itself.
    config()->set('fin-protector.check.accept', [...$accept, 'no-box' => [Pages\LeftOut::class, ClosedProfile::class], 'own-check' => [Pages\ListedRule::class]]);

    $check = finProtectorAccessCheck(['--strict' => true]);

    expect([$check['exit'], $check['warnings'], $check['accepted']])->toBe([1, 2, 17])
        ->and($check['found'])->toContain(['invalid-accept-entry', 'own-check', 'is a note, which never fails a run', 'remove it from check.accept in config/fin-protector.php']);
});

it('takes a key that opens two classes by the key', function (): void {
    Host::make(desk: [Pages\Settings::class, Billing\Pages\Settings::class], config: ['exclude' => [Billing\Pages\Settings::class], 'check.accept' => ['same-key' => ['settings.view']]]);

    $check = finProtectorAccessCheck(['--strict' => true]);

    expect([$check['exit'], $check['errors'], $check['warnings'], $check['accepted']])->toBe([0, 0, 0, 1]);
});

it('ends on a class that asks for its own key while its declaration is read, and names both keys', function (): void {
    Host::make(desk: [Pages\AsksForItself::class]);

    $asked = app(PanelContext::class)->within(Filament::getPanel('desk'), Pages\AsksForItself::permissionKey(...));
    app(PermissionRegistry::class)->forget();
    $shown = finProtectorEntry(Pages\AsksForItself::class, 'desk')->keys['view'];

    expect($asked)->not->toBe($shown)
        ->and(finProtectorAccessFound())->toBe([
            ['no-box', Pages\AsksForItself::class, "its RequiresPermission trait asks for {$asked}, and the editor shows {$shown}", "pin {$shown} with keys: on its attribute or under overrides in config/fin-protector.php"],
        ]);
});

it('says the rest where a list of classes cannot be asked for, or holds what is no class', function (): void {
    $leftOut = [ThrowingPages::class, OddWidgets::class, Pages\LeftOut::class, ThingsResource::class];

    // One widget costs the panel its whole list of them. Of a resource that is left out the registry tells nothing.
    Host::make(desk: [ThrowingSort::class, Widgets\ListedStats::class, Pages\ListedOpen::class, ...$leftOut], config: ['exclude' => $leftOut]);

    expect(finProtectorAccessFound())->toBe([
        ['class-failed', 'desk', 'getWidgets could not be asked, so not all its widgets were checked: sort failed', 'mend the widget of the panel that fails'],
        finProtectorAccessNoBox(Pages\LeftOut::class, 'left-out.view'),
        finProtectorAccessNoBox(ResourceStats::class, 'resource-stats.view', FIN_PROTECTOR_ACCESS_LIST_IT),
        ['not-enforced', Pages\ListedOpen::class, 'nothing checks listed-open.view, so it is open to every panel user', FIN_PROTECTOR_ACCESS_ADD],
    ]);
});

it('cannot see a widget that only a Blade view names, until a discovery class lists it', function (): void {
    // No class of the host names the widget. A view that draws it is read by nobody.
    Host::make(desk: [Pages\AsksIt::class]);

    // The widget is closed all the same: its key is one no role can be given.
    expect(finProtectorAccessFound())->toBe([])
        ->and(app(PermissionRegistry::class)->find('header-stats.view'))->toBeNull();

    config()->set('fin-protector.resolvers.discovery', AddingDiscovery::class);

    expect(finProtectorAccessFound())->toBe([
        ['no-box', Widgets\HeaderStats::class, 'its RequiresPermission trait asks for header-stats.view, and the editor shows header_stats', 'pin header_stats with keys: on its attribute or under overrides in config/fin-protector.php'],
    ]);
});

it('says of a widget only a page shows what it says of one the panel lists', function (): void {
    Host::make(desk: [Pages\WithHeader::class, OnPages\Pages\WithForgetful::class, OnPages\Pages\SalesPage::class]);

    // Header stats and Totals ask, and have their box in the row of their page.
    expect(finProtectorAccessFound())->toBe([
        ['not-enforced', OnPages\Widgets\TopCustomers::class, 'nothing checks top-customers.view, so everyone who opens a page with it sees it', FIN_PROTECTOR_ACCESS_ADD],
        ['trait-not-called', OnPages\Widgets\Forgetful::class, 'its canView() stands in place of the RequiresPermission trait\'s and does not ask it, so nothing checks forgetful.view', 'call static::hasPermission() in it'],
    ]);

    // A key two of them build is one box that opens both.
    config()->set('fin-protector.overrides', [OnPages\Widgets\TopCustomers::class => ['only' => ['view'], 'keys' => ['view' => 'totals.view']]]);

    expect(finProtectorAccessFound())->toContain(finProtectorAccessSameKey('totals.view', [OnPages\Widgets\Totals::class, OnPages\Widgets\TopCustomers::class]));
});

it('says of a widget with the trait that its box is missing where every page that shows it is left out', function (array $config, string $wayOut, string $ofThePage): void {
    Host::make(desk: [OnPages\Pages\Heir::class, OnPages\Pages\Board::class], config: $config);

    expect(finProtectorAccessFound())->toContain(
        finProtectorAccessNoBox(OnPages\Widgets\Totals::class, 'totals.view', $wayOut),
        finProtectorAccessNoBox(OnPages\Widgets\Visits::class, 'visits.view', $wayOut),
        finProtectorAccessNoBox(OnPages\Pages\Board::class, 'board.view', $ofThePage),
    );
})->with([
    'the pages under exclude' => [['exclude' => [OnPages\Pages\Heir::class, OnPages\Pages\Board::class]], FIN_PROTECTOR_ACCESS_LIST_IT, FIN_PROTECTOR_ACCESS_NOT_EXCLUDED],
    'the whole panel' => [['exclude_panels' => ['desk']], FIN_PROTECTOR_ACCESS_NOT_SKIPPED, FIN_PROTECTOR_ACCESS_NOT_SKIPPED],
]);

it('says of a page whose widgets cannot be asked for that not all of them were checked, once, with a way to accept it', function (): void {
    Host::make(desk: [OnPages\Pages\NeedsRecord::class]);

    $words = ['class-failed', OnPages\Pages\NeedsRecord::class, 'getHeaderWidgets could not be asked, so not all its widgets were checked: Typed property '.OnPages\Pages\NeedsRecord::class.'::$record must not be accessed before initialization', 'let getHeaderWidgets answer without a record and a user, or accept the finding'];

    expect(finProtectorAccessFound())->toBe([$words])
        ->and(finProtectorAccessCheck()['exit'])->toBe(0)
        ->and(finProtectorAccessCheck(['--strict' => true])['exit'])->toBe(1);

    config()->set('fin-protector.check.accept', ['class-failed' => [OnPages\Pages\NeedsRecord::class]]);

    expect(finProtectorAccessCheck(['--strict' => true])['exit'])->toBe(0);
});

it('asks a page once for its widgets, whatever it says of them', function (): void {
    Host::make(desk: [OnPages\Pages\CountsItself::class]);
    finProtectorRowsInPlace();
    app(PermissionRegistry::class)->keys();
    OnPages\Pages\CountsItself::$asked = 0;

    // The registry has asked already. The check asks for itself, because the registry keeps no class that has no box.
    $part = app(AccessReading::class);
    [$part->findings(), $part->notes(), $part->shared()];

    expect(OnPages\Pages\CountsItself::$asked)->toBe(1);
});

it('sends no statement of its own, and leaves the panel and the guard as they were', function (): void {
    $statements = [];
    $listening = false;

    DB::listen(static function ($query) use (&$statements, &$listening): void {
        if ($listening) {
            // How many keys a guard has is the host's and no question more.
            $statements[] = preg_replace('/\(\?(, \?)*\)/', '(?)', $query->sql);
        }
    });

    $check = function () use (&$statements, &$listening): array {
        app(PermissionRegistry::class)->forget();
        finProtectorRowsInPlace();
        [$statements, $listening] = [[], true];
        finProtectorCheck();
        $listening = false;

        return $statements;
    };

    // One key by hand, so that a guard has a row to look for on both hosts.
    config()->set('fin-protector.custom', ['by-hand' => ['label' => 'By hand']]);
    HostTree::make();
    $without = $check();

    Host::every();
    config()->set('fin-protector.overrides', [Timeline::class => [], EntryCount::class => []]);
    config()->set('fin-protector.exclude', [Pages\LeftOut::class, Pages\LeftOutForgot::class, Pages\LeftOutOpen::class, ThingsResource::class, TraitResource::class, TraitPageResource::class]);
    Filament::setCurrentPanel(Filament::getPanel('counter'));
    $guard = auth()->getDefaultDriver();
    $rows = Permission::query()->count();

    expect($without)->not->toBe([])
        ->and($check())->toBe($without)
        ->and(Permission::query()->count())->toBeGreaterThan($rows)
        ->and(Filament::getCurrentPanel())->toBe(Filament::getPanel('counter'))
        ->and(auth()->getDefaultDriver())->toBe($guard);

    // The part by itself sends nothing at all.
    [$statements, $listening] = [[], true];
    $part = app(AccessReading::class);
    $found = [$part->findings(), $part->notes(), $part->shared()];
    $listening = false;

    expect($found[0])->not->toBe([])
        ->and($found[1])->not->toBe([])
        ->and($statements)->toBe([]);
});

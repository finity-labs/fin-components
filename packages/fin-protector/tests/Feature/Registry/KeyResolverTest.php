<?php

declare(strict_types=1);

use Acme\Audit\Pages\Timeline;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\KeyResolver;
use FinityLabs\FinProtector\Registry\PanelContext;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Pages\AuditLog;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\Pages\GeneralSettings;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ByAttribute;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ThrowingSort;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\BadKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\KeysByMethod;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\NamesAnotherKey;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\NamesItsOwnKey;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\ColonKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\DigitKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\PanelNamingKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\RegistrationKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\RenamingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\WrappingKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\ListPosts;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;
use Illuminate\Container\Container;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * The pages and the widgets of the fixture folders that hold one. Each
 * folder is named, so a class made for a test of its own is not swept in.
 *
 * @return array{pages: list<class-string<Page>>, widgets: list<class-string<Widget>>}
 */
function finProtectorKeyResolverClasses(): array
{
    $fixtures = dirname(__DIR__, 2).'/Fixtures/';
    $classes = ['pages' => [], 'widgets' => []];

    foreach (['Acme', 'Clusters', 'Declarations', 'Keys', 'Pages', 'Resources/Posts/Widgets', 'Widgets'] as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixtures.$folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $class = 'FinityLabs\\FinProtector\\Tests\\Fixtures\\'.str_replace('/', '\\', substr((string) $file, strlen($fixtures), -strlen('.php')));

            // A panel that sorts this widget loses its whole list, and every other widget with it.
            if ($class === ThrowingSort::class) {
                continue;
            }

            // A resource's own page is never listed, so the registry has no key to compare.
            if (is_subclass_of($class, Page::class) && ! is_subclass_of($class, ResourcePage::class)) {
                $classes['pages'][] = $class;
            }

            if (is_subclass_of($class, Widget::class)) {
                $classes['widgets'][] = $class;
            }
        }
    }

    return $classes;
}

/**
 * The keys of one class with a panel current.
 *
 * @return array<string, string|null>
 */
function finProtectorResolvedKeysOn(string $panel, string $class, EntityType $type = EntityType::Page): array
{
    return app(PanelContext::class)->within(Filament::getPanel($panel), fn (): array => app(KeyResolver::class)->keys($class, $type));
}

it('gives every page and widget the keys the registry has for it', function (array $settings): void {
    ['pages' => $pages, 'widgets' => $widgets] = finProtectorKeyResolverClasses();

    foreach (['admin', 'staff'] as $panel) {
        Filament::getPanel($panel)->pages($pages)->widgets($widgets);
    }

    // Naming a class under overrides lists it, so each of them has a key to compare.
    $settings['overrides'] = [...array_fill_keys([...$pages, ...$widgets], []), ...($settings['overrides'] ?? [])];

    foreach ($settings as $setting => $value) {
        config()->set('fin-protector.'.$setting, $value);
    }

    $compared = ['admin' => [], 'staff' => []];
    $different = [];

    foreach (FinProtector::entities() as $entry) {
        $entity = $entry->entity;
        $keys = finProtectorResolvedKeysOn($entity->panel, $entity->class, $entity->type);
        $compared[$entity->panel][] = $entity->class;

        // The ones without a usable key are there too, with null: the ability is the class's, and its box is missing.
        if (array_filter($keys, is_string(...)) !== $entry->keys || array_keys($keys) !== $entity->abilities) {
            $different[] = [$entity->class, $entity->panel, $keys, $entry->keys];
        }
    }

    $count = count($compared['admin']) + count($compared['staff']);

    expect($different)->toBe([], $count.' classes were compared')
        ->and($count)->toBeGreaterThan(0)
        ->and(array_diff([...$pages, ...$widgets], $compared['admin']))->toBe([], 'not compared on admin, of '.$count)
        ->and(array_diff([...$pages, ...$widgets], $compared['staff']))->toBe([], 'not compared on staff, of '.$count);
})->with([
    'as shipped' => [[]],
    'the ability first, in Pascal case' => [['keys' => ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal']]],
    'the folders last, in snake case' => [['keys' => ['format' => '{model}/{ability}/{folders}', 'case' => 'snake', 'ability_case' => 'kebab']]],
    'three settings that say nothing' => [['keys' => ['format' => '{nothing}', 'case' => 'loud', 'ability_case' => 7]]],
    'key settings that are no array' => [['keys' => 'none']],
    'a pinned base and an added ability' => [['overrides' => [SalesReport::class => ['key' => 'pinned-sales', 'add' => ['export']], RevenueChart::class => ['key' => 'pinned chart']]]],
    'exact keys, one of digits and one spatie reads as two' => [['overrides' => [
        SalesReport::class => ['keys' => ['view' => 'view_sales', 'export' => 'sales out'], 'add' => ['export' => 'Export']],
        RevenueChart::class => ['keys' => ['view' => '2024']],
        AuditLog::class => ['keys' => ['view' => 'audit|log']],
    ]]],
    'an override that is no array' => [['overrides' => [SalesReport::class => 'x']]],
    'a builder that throws for one ability and is silent on another' => [['resolvers' => ['keys' => ColonKeys::class], 'overrides' => [SalesReport::class => ['add' => ['delete', 'deleteAny']]]]],
    'a builder around the package\'s own' => [['resolvers' => ['keys' => WrappingKeys::class]]],
    'a builder that answers with digits' => [['resolvers' => ['keys' => DigitKeys::class]]],
    'a builder that does not exist' => [['resolvers' => ['keys' => 'App\\Nothing']]],
    'default abilities and exclude that are no array' => [['default_abilities' => 'x', 'exclude' => 'y']],
]);

it('reads a key where the class, the config or the app\'s builder gives it', function (string $class, string $ability, array $settings, string $key): void {
    foreach ($settings as $setting => $value) {
        config()->set('fin-protector.'.$setting, $value);
    }

    expect(app(KeyResolver::class)->key($class, $ability))->toBe($key);
})->with([
    'nothing said: the page\'s folder and name' => [SalesReport::class, 'view', [], 'reports.sales-report.view'],
    'nothing said: the widget\'s name' => [RevenueChart::class, 'view', [], 'revenue-chart.view'],
    'nothing said: a page of a package' => [Timeline::class, 'view', [], 'audit.timeline.view'],
    'an ability the attribute adds' => [GeneralSettings::class, 'save', [], 'general-settings.save'],
    'an exact key on the attribute' => [BadKeys::class, 'export', [], 'audit.export'],
    'an exact key from a static method' => [KeysByMethod::class, 'view', [], 'reports.sales'],
    'an exact key in the config, over the method\'s' => [KeysByMethod::class, 'view', ['overrides' => [KeysByMethod::class => ['keys' => ['view' => 'open sales']]]], 'open sales'],
    'a pinned base in the config' => [SalesReport::class, 'view', ['overrides' => [SalesReport::class => ['key' => 'pinned-sales']]], 'pinned-sales.view'],
    'the key settings' => [SalesReport::class, 'view', ['keys' => ['format' => '{ability}:{folders}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal']], 'View:Reports:SalesReport'],
    'the app\'s key builder' => [SalesReport::class, 'view', ['resolvers' => ['keys' => ColonKeys::class]], 'View:SalesReport'],
    'an exact key, which no builder is asked for' => [KeysByMethod::class, 'view', ['resolvers' => ['keys' => ColonKeys::class]], 'reports.sales'],
]);

it('gives a class the key of each panel where the app\'s builder reads the panel', function (): void {
    config()->set('fin-protector.resolvers', ['keys' => PanelNamingKeys::class]);

    foreach (['admin', 'staff'] as $panel) {
        Filament::getPanel($panel)->pages([SalesReport::class]);
    }

    expect(finProtectorResolvedKeysOn('admin', SalesReport::class))->toBe(['view' => 'admin/admin/SalesReport/view'])
        ->and(finProtectorResolvedKeysOn('staff', SalesReport::class))->toBe(['view' => 'staff/staff/SalesReport/view'])
        ->and(finProtectorResolvedKeysOn('admin', SalesReport::class))->toBe(finProtectorEntry(SalesReport::class, 'admin')->keys)
        ->and(finProtectorResolvedKeysOn('staff', SalesReport::class))->toBe(finProtectorEntry(SalesReport::class, 'staff')->keys)
        // With no panel current it is the default one's.
        ->and(app(KeyResolver::class)->key(SalesReport::class))->toBe('admin/admin/SalesReport/view');
});

it('knows nothing of how a class is registered, which is its limit with a builder that reads it', function (): void {
    config()->set('fin-protector.resolvers', ['keys' => RegistrationKeys::class]);
    Filament::getPanel('admin')->pages([SalesReport::class]);

    $keys = fn (string $class, EntityType $type): array => [finProtectorEntry($class, 'admin')->keys['view'], finProtectorResolvedKeysOn('admin', $class, $type)['view']];

    // On the panel's own lists by name: the same key on both paths.
    expect($keys(SalesReport::class, EntityType::Page))->toBe(['plain/0/0/reports.sales-report.view', 'plain/0/0/reports.sales-report.view'])
        ->and($keys(RevenueChart::class, EntityType::Widget))->toBe(['plain/0/0/revenue-chart.view', 'plain/0/0/revenue-chart.view'])
        // There as a configuration, and shown by a resource alone: another key than the editor's.
        ->and($keys(Reports::class, EntityType::Page))->toBe(['other/1/0/reports.view', 'plain/0/0/reports.view'])
        ->and($keys(PostStats::class, EntityType::Widget)[0])->toStartWith('other/0/1/')
        ->and($keys(PostStats::class, EntityType::Widget)[1])->toStartWith('plain/0/0/');
});

it('gives a name nobody holds for a key that cannot be a permission name', function (string $ability, array $settings): void {
    foreach ($settings as $setting => $value) {
        config()->set('fin-protector.'.$setting, $value);
    }

    expect(app(KeyResolver::class)->keys(SalesReport::class, EntityType::Page))->toHaveKey($ability, null)
        ->and(app(KeyResolver::class)->key(SalesReport::class, $ability))->toBe(SalesReport::class.'::'.$ability);
})->with([
    'an exact key of digits' => ['view', ['overrides' => [SalesReport::class => ['keys' => ['view' => '2024']]]]],
    'a builder that answers with digits' => ['view', ['resolvers' => ['keys' => DigitKeys::class]]],
    'a builder that answers with nothing' => ['delete', ['resolvers' => ['keys' => ColonKeys::class], 'overrides' => [SalesReport::class => ['add' => ['delete']]]]],
    'a builder that throws' => ['deleteAny', ['resolvers' => ['keys' => ColonKeys::class], 'overrides' => [SalesReport::class => ['add' => ['deleteAny']]]]],
]);

it('never gives a resource or its page the key of the model, which a role can hold', function (string $class): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::create(['name' => 'post.view', 'guard_name' => 'web']));
    $user = User::create(['name' => 'U', 'email' => 'u@example.test'])->assignRole($role);

    $key = app(KeyResolver::class)->key($class);

    expect($key)->toBe($class.'::view')
        ->and($user->can('post.view'))->toBeTrue()
        ->and($user->can($key))->toBeFalse();
})->with([
    'a resource' => [PostResource::class],
    'a resource that pins its base to the model\'s' => [ByAttribute::class],
    'a resource\'s page' => [ListPosts::class],
]);

it('gives every resource the keys of the registry\'s first entry for it, whichever panel is current', function (?string $current): void {
    config()->set('fin-protector.resolvers', ['keys' => PanelNamingKeys::class]);
    config()->set('fin-protector.exclude', [PostReviewResource::class]);
    Filament::setCurrentPanel($current === null ? null : Filament::getPanel($current));

    $first = [];

    foreach (FinProtector::entities() as $entry) {
        if ($entry->entity->type === EntityType::Resource) {
            $first[$entry->entity->class] ??= $entry->keys;
        }
    }

    // One of them is on a panel by name, one as a configuration alone.
    expect($first)->toHaveKeys([PostResource::class, ThingResource::class]);

    foreach ($first as $class => $keys) {
        expect(app(KeyResolver::class)->ofResource($class))->toBe($keys, $class);
    }

    // Left out by the config, and on no panel.
    expect(app(KeyResolver::class)->ofResource(PostReviewResource::class))->toBe([])
        ->and(app(KeyResolver::class)->ofResource(ByAttribute::class))->toBe([]);
})->with(['no panel' => [null], 'the first' => ['admin'], 'the second' => ['staff']]);

it('names the class and what it has when it is asked for an ability the class does not have', function (): void {
    config()->set('fin-protector.overrides', [SalesReport::class => ['add' => ['export']]]);

    expect(fn (): string => app(KeyResolver::class)->key(SalesReport::class, 'exprot'))
        ->toThrow(InvalidArgumentException::class, SalesReport::class.' has no ability [exprot]. It has: view, export.');
});

it('keeps its own key for a class whose declaration names another class\'s', function (array $order): void {
    Filament::getPanel('staff')->pages([SalesReport::class, NamesAnotherKey::class]);
    $keys = [];

    foreach ($order as $class) {
        $keys[$class] = app(KeyResolver::class)->key($class);
    }

    expect($keys[NamesAnotherKey::class])->toBe('fixtures.page-trait.names-another-key.view')
        ->and($keys[SalesReport::class])->toBe('reports.sales-report.view')
        ->and(finProtectorEntry(NamesAnotherKey::class, 'staff')->keys)->toBe(['view' => $keys[NamesAnotherKey::class]])
        ->and(finProtectorEntry(NamesAnotherKey::class, 'staff')->description)->toBe('Belongs to reports.sales-report.view');
})->with([
    'the one that names it first' => [[NamesAnotherKey::class, SalesReport::class]],
    'the one that is named first' => [[SalesReport::class, NamesAnotherKey::class]],
]);

it('comes to an end for a class whose declaration names its own key', function (): void {
    app(KeyResolver::class)->key(NamesItsOwnKey::class);
})->throwsNoExceptions();

it('gives a class whose declaration names its own key the one the editor shows', function (): void {
    Filament::getPanel('staff')->pages([NamesItsOwnKey::class]);

    $entry = finProtectorEntry(NamesItsOwnKey::class, 'staff');

    expect(app(KeyResolver::class)->key(NamesItsOwnKey::class))->toBe('fixtures.page-trait.names-its-own-key.view')
        ->and($entry->keys)->toBe(['view' => 'fixtures.page-trait.names-its-own-key.view'])
        // The registry reads the class from outside, so there the description has the key and nothing is wrong.
        ->and($entry->description)->toBe('Key: fixtures.page-trait.names-its-own-key.view')
        ->and(finProtectorRegistryFindings(NamesItsOwnKey::class))->toBe([]);
});

it('gives the class\'s own key where a discovery class of the app\'s renames it', function (): void {
    config()->set('fin-protector.resolvers', ['discovery' => RenamingDiscovery::class]);

    expect(finProtectorEntry(OrderResource::class, 'staff')->keys['viewAny'])->toBe('ViewAny:Order')
        ->and(finProtectorResolvedKeysOn('staff', OrderResource::class, EntityType::Resource)['viewAny'])->toBe('order.viewAny');
});

it('builds a key once, until one of the package\'s settings changes', function (): void {
    config()->set('fin-protector.resolvers', ['keys' => WrappingKeys::class]);
    WrappingKeys::$asked = [];
    $resolver = app(KeyResolver::class);

    expect($resolver->key(SalesReport::class))->toBe('reports.sales-report.view')
        ->and($resolver->key(SalesReport::class))->toBe('reports.sales-report.view')
        ->and(WrappingKeys::$asked)->toBe(['view']);

    config()->set('app.name', 'Another');

    expect($resolver->key(SalesReport::class))->toBe('reports.sales-report.view')
        ->and(WrappingKeys::$asked)->toBe(['view']);

    config()->set('fin-protector.keys.format', '{ability}:{model}');

    expect($resolver->key(SalesReport::class))->toBe('view:sales-report')
        ->and(WrappingKeys::$asked)->toBe(['view', 'view']);
});

it('is one object for one request or job, and a new one for the next', function (): void {
    $resolver = app(KeyResolver::class);
    $scoped = (new ReflectionProperty(Container::class, 'scopedInstances'))->getValue(app());

    // On this list is what Laravel drops between two requests and two jobs. Only this one is dropped here, so nothing the test host bound goes with it.
    expect(app(KeyResolver::class))->toBe($resolver)
        ->and($scoped)->toContain(KeyResolver::class);

    app()->forgetInstance(KeyResolver::class);

    expect(app(KeyResolver::class))->not->toBe($resolver);
});

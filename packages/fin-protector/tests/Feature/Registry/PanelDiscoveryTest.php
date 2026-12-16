<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Widgets\AccountWidget;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Models\Media;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Pages\AuditLog;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Widgets\StorageUsage;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\Pages\GeneralSettings;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\SettingsCluster;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ByAttribute;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ByMethods;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\ListPosts;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\PostAnalytics;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;

/**
 * The classes discovery listed, by type and panel.
 *
 * @param  list<Entity>  $entities
 *
 * @return array<string, array<string, list<class-string>>>
 */
function finProtectorListed(array $entities): array
{
    $listed = [];

    foreach ($entities as $entity) {
        $listed[$entity->type->value][$entity->panel][] = $entity->class;
    }

    return $listed;
}

it('finds every resource on every panel, configurations included', function (): void {
    $resources = finProtectorListed(finProtectorDiscover()->entities)['resource'];

    expect(array_keys($resources))->toBe(['admin', 'staff'])
        ->and($resources['admin'])->toEqualCanonicalizing([PostResource::class, RoleResource::class, MediaResource::class, ThingResource::class])
        ->and($resources['staff'])->toEqualCanonicalizing([PostResource::class, PostReviewResource::class, OrderResource::class]);
});

it('gives a resource registered several times in one panel one entry, with its configuration keys', function (): void {
    $result = finProtectorDiscover();
    $orders = array_values(array_filter($result->entities, fn (Entity $entity): bool => $entity->class === OrderResource::class));
    $thing = finProtectorEntity($result, ThingResource::class, 'admin');
    $post = finProtectorEntity($result, PostResource::class, 'admin');

    expect($orders)->toHaveCount(1)
        ->and($orders[0]->panel)->toBe('staff')
        ->and($orders[0]->configurationKeys)->toBe(['open', 'closed'])
        ->and($orders[0]->registeredPlainly)->toBeFalse()
        ->and($thing->configurationKeys)->toBe(['archive'])
        ->and($thing->registeredPlainly)->toBeFalse()
        ->and($post->configurationKeys)->toBe([])
        ->and($post->registeredPlainly)->toBeTrue();
});

it('keeps one entry for a resource registered plainly and as a configuration', function (): void {
    Filament::getPanel('staff')->resources([OrderResource::class]);

    $orders = array_values(array_filter(finProtectorDiscover()->entities, fn (Entity $entity): bool => $entity->class === OrderResource::class));

    expect($orders)->toHaveCount(1)
        ->and($orders[0]->configurationKeys)->toBe(['open', 'closed'])
        ->and($orders[0]->registeredPlainly)->toBeTrue();
});

it('gives a resource on two panels one entry per panel', function (): void {
    $result = finProtectorDiscover();
    $posts = array_values(array_filter($result->entities, fn (Entity $entity): bool => $entity->class === PostResource::class));

    expect(array_map(fn (Entity $entity): string => $entity->panel, $posts))->toBe(['admin', 'staff'])
        ->and($posts[0]->abilities)->toBe($posts[1]->abilities);
});

it('gives a resource the six basic abilities and its model', function (): void {
    $result = finProtectorDiscover();
    $six = ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'];

    $orders = finProtectorEntity($result, OrderResource::class, 'staff');
    $media = finProtectorEntity($result, MediaResource::class, 'admin');
    $things = finProtectorEntity($result, ThingResource::class, 'admin');

    expect($orders->abilities)->toBe($six)
        ->and($orders->model)->toBe(Order::class)
        ->and($orders->usesSoftDeletes)->toBeFalse()
        ->and($orders->declaredOnClass)->toBeFalse()
        ->and($orders->namedInConfig)->toBeFalse()
        ->and($media->abilities)->toBe($six)
        ->and($media->model)->toBe(Media::class)
        ->and($things->abilities)->toBe($six)
        ->and($things->model)->toBe(Thing::class);
});

it('adds the four soft-delete abilities only for a model that uses SoftDeletes', function (): void {
    $result = finProtectorDiscover();
    $four = ['restore', 'restoreAny', 'forceDelete', 'forceDeleteAny'];

    $posts = finProtectorEntity($result, PostResource::class, 'admin');

    expect($posts->usesSoftDeletes)->toBeTrue()
        ->and($posts->model)->toBe(Post::class)
        ->and($posts->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny', 'publish']);

    foreach ([[OrderResource::class, 'staff'], [MediaResource::class, 'admin'], [ThingResource::class, 'admin']] as [$class, $panel]) {
        $entity = finProtectorEntity($result, $class, $panel);

        expect($entity->usesSoftDeletes)->toBeFalse()
            ->and(array_intersect($four, $entity->abilities))->toBe([]);
    }
});

it('offers replicate and reorder only when they are added', function (): void {
    foreach (finProtectorDiscover()->entities as $entity) {
        // The package's own roles row adds replicate in its declaration, and no other row has either.
        expect(array_values(array_intersect(['replicate', 'reorder'], $entity->abilities)))->toBe($entity->class === RoleResource::class ? ['replicate'] : []);
    }

    config()->set('fin-protector.overrides', [OrderResource::class => ['add' => ['replicate', 'reorder' => 'Reorder orders']]]);

    $result = finProtectorDiscover();
    $orders = finProtectorEntity($result, OrderResource::class, 'staff');

    expect($orders->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny', 'replicate', 'reorder'])
        ->and($orders->abilityLabels)->toBe(['reorder' => 'Reorder orders'])
        ->and(finProtectorEntity($result, MediaResource::class, 'admin')->abilities)->not->toContain('replicate');
});

it('gives the same entry from the attribute and from the methods', function (): void {
    Filament::getPanel('staff')->resources([ByAttribute::class, ByMethods::class]);

    $result = finProtectorDiscover();
    $fromAttribute = finProtectorEntity($result, ByAttribute::class, 'staff');
    $fromMethods = finProtectorEntity($result, ByMethods::class, 'staff');

    expect($fromAttribute->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'deleteAny', 'publish'])
        ->and($fromAttribute->abilityLabels)->toBe(['publish' => 'Publish post'])
        ->and($fromAttribute->group)->toBe('Blog')
        ->and($fromAttribute->label)->toBe('Posts')
        ->and($fromAttribute->description)->toBe('Articles')
        ->and($fromAttribute->key)->toBe('post')
        ->and($fromAttribute->declaredOnClass)->toBeTrue();

    foreach (['abilities', 'abilityLabels', 'model', 'group', 'label', 'description', 'key', 'declaredOnClass', 'namedInConfig'] as $property) {
        expect($fromMethods->{$property})->toBe($fromAttribute->{$property});
    }
});

it('reads a declaration on a resource, from the attribute and from the methods', function (): void {
    $result = finProtectorDiscover();

    $posts = finProtectorEntity($result, PostResource::class, 'staff');
    $reviews = finProtectorEntity($result, PostReviewResource::class, 'staff');

    expect($posts->abilities)->toContain('publish')
        ->and($posts->abilities)->not->toContain('deleteAny')
        ->and($posts->abilityLabels)->toBe(['publish' => 'Publish post'])
        ->and($posts->group)->toBe('Blog')
        ->and($posts->declaredOnClass)->toBeTrue()
        ->and($reviews->abilities)->toBe(['viewAny', 'view', 'approve'])
        ->and($reviews->abilityLabels)->toBe(['approve' => 'Approve post'])
        ->and($reviews->declaredOnClass)->toBeTrue();
});

it('lists a page and a widget that carry the attribute', function (): void {
    $result = finProtectorDiscover();

    $settings = finProtectorEntity($result, GeneralSettings::class, 'admin');
    $chart = finProtectorEntity($result, RevenueChart::class, 'admin');

    expect($settings->type)->toBe(EntityType::Page)
        ->and($settings->abilities)->toBe(['view', 'save'])
        ->and($settings->abilityLabels)->toBe(['save' => 'Save settings'])
        ->and($settings->declaredOnClass)->toBeTrue()
        ->and($settings->namedInConfig)->toBeFalse()
        ->and($settings->model)->toBeNull()
        ->and($chart->type)->toBe(EntityType::Widget)
        ->and($chart->abilities)->toBe(['view'])
        ->and($chart->declaredOnClass)->toBeTrue();
});

it('lists a page and a widget that have a permission method', function (): void {
    $result = finProtectorDiscover();

    $reports = finProtectorEntity($result, Reports::class, 'admin');
    $stats = finProtectorEntity($result, PostStats::class, 'admin');

    expect($reports->type)->toBe(EntityType::Page)
        ->and($reports->abilities)->toBe(['view'])
        ->and($reports->group)->toBe('Reporting')
        ->and($reports->configurationKeys)->toBe(['monthly'])
        ->and($reports->registeredPlainly)->toBeFalse()
        ->and($reports->declaredOnClass)->toBeTrue()
        ->and($stats->type)->toBe(EntityType::Widget)
        ->and($stats->abilities)->toBe(['view'])
        ->and($stats->label)->toBe('Post statistics');
});

it('lists a page and a widget that the host names under overrides', function (): void {
    config()->set('fin-protector.overrides', [
        AuditLog::class => ['label' => 'Audit log', 'add' => ['export' => 'Export the log']],
        StorageUsage::class => ['label' => 'Storage usage'],
    ]);

    $result = finProtectorDiscover();
    $log = finProtectorEntity($result, AuditLog::class, 'admin');
    $usage = finProtectorEntity($result, StorageUsage::class, 'admin');

    expect($log->type)->toBe(EntityType::Page)
        ->and($log->abilities)->toBe(['view', 'export'])
        ->and($log->abilityLabels)->toBe(['export' => 'Export the log'])
        ->and($log->label)->toBe('Audit log')
        ->and($log->declaredOnClass)->toBeFalse()
        ->and($log->namedInConfig)->toBeTrue()
        ->and($usage->type)->toBe(EntityType::Widget)
        ->and($usage->abilities)->toBe(['view'])
        ->and($usage->label)->toBe('Storage usage')
        ->and($usage->namedInConfig)->toBeTrue()
        ->and(finProtectorFindings($result, AuditLog::class))->toBe([])
        ->and(finProtectorFindings($result, StorageUsage::class))->toBe([]);
});

it('lists no page or widget that does not ask', function (): void {
    $listed = finProtectorListed(finProtectorDiscover()->entities);

    expect($listed['page'])->toBe(['admin' => [GeneralSettings::class, Reports::class]])
        ->and(array_keys($listed['widget']))->toBe(['admin', 'staff'])
        ->and($listed['widget']['admin'])->toEqualCanonicalizing([RevenueChart::class, PostStats::class])
        ->and($listed['widget']['staff'])->toBe([PostStats::class]);

    $classes = array_merge(...array_values($listed['page']), ...array_values($listed['widget']));

    expect($classes)->not->toContain(Dashboard::class)
        ->and($classes)->not->toContain(AccountWidget::class)
        ->and($classes)->not->toContain(SettingsCluster::class)
        ->and($classes)->not->toContain(AuditLog::class)
        ->and($classes)->not->toContain(StorageUsage::class);
});

it('finds a widget that sits only on a resource, on each panel the resource is on', function (): void {
    $result = finProtectorDiscover();

    foreach (Filament::getPanels() as $panel) {
        expect($panel->getWidgets())->not->toContain(PostStats::class);
    }

    expect(finProtectorEntity($result, PostStats::class, 'admin'))->not->toBeNull()
        ->and(finProtectorEntity($result, PostStats::class, 'staff'))->not->toBeNull();
});

it('never gives a resource page a row, and records a declaration found on one', function (): void {
    $result = finProtectorDiscover();
    $classes = array_map(fn (Entity $entity): string => $entity->class, $result->entities);

    expect($classes)->not->toContain(PostAnalytics::class)
        ->and($classes)->not->toContain(ListPosts::class)
        ->and(finProtectorFindings($result, PostAnalytics::class))->toBe([
            [FindingType::MisplacedDeclaration, ['resource' => PostResource::class], 'admin'],
            [FindingType::MisplacedDeclaration, ['resource' => PostResource::class], 'staff'],
        ])
        ->and(finProtectorFindings($result, ListPosts::class))->toBe([])
        ->and($result->findings)->toHaveCount(2);
});

it('gives one model the union of what its resources end up with, and each resource only its own', function (): void {
    $result = finProtectorDiscover();

    expect($result->abilitiesOfModel(Post::class))->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny', 'publish', 'approve'])
        ->and(finProtectorEntity($result, PostReviewResource::class, 'staff')->abilities)->toBe(['viewAny', 'view', 'approve'])
        ->and(finProtectorEntity($result, PostResource::class, 'staff')->abilities)->not->toContain('approve')
        ->and($result->abilitiesOfModel(Order::class))->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']);
});

it('gives the same result on a second run of the same object', function (): void {
    $discovery = app(PanelDiscovery::class);

    expect($discovery->discover())->toEqual($discovery->discover());
});

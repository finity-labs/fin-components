<?php

declare(strict_types=1);

use Acme\Audit\Pages\Timeline;
use Acme\Audit\Resources\Entries\EntryResource;
use Acme\Audit\Resources\Entries\UserResource;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesEveryOrderKey;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesSomePostKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Shop\OrderItems\OrderItemResource;
use Illuminate\Support\Facades\Gate;

/**
 * The staff panel with a resource on a model in a sub-folder, a page in a
 * sub-folder and three classes of a package added to it, and a policy for
 * two of the standing models. The package's own model finds its policy the
 * way Laravel finds one by name, with no registration.
 */
function finProtectorWholePanel(): void
{
    Filament::getPanel('staff')
        ->resources([OrderItemResource::class, EntryResource::class, UserResource::class])
        ->pages([SalesReport::class, Timeline::class]);

    config()->set('fin-protector.overrides', [Timeline::class => []]);

    Gate::policy(Post::class, NamesSomePostKeys::class);
    Gate::policy(Order::class, NamesEveryOrderKey::class);
}

/**
 * Every entry as one line: type, panel, class, package, group, label,
 * policy state, then its keys.
 *
 * @return list<string>
 */
function finProtectorWholeRows(): array
{
    return array_map(fn ($entry): string => implode(' | ', [
        $entry->entity->type->value,
        $entry->entity->panel,
        class_basename($entry->entity->class),
        $entry->entity->package ?? '-',
        $entry->group ?? '-',
        $entry->label,
        $entry->policy?->state->value ?? '-',
        implode(' ', $entry->keys),
    ]), FinProtector::entities());
}

it('returns every entry of the test panels through the facade: sub-folders, pages, widgets and a package', function (): void {
    finProtectorWholePanel();

    expect(finProtectorWholeRows())->toBe([
        'resource | admin | PostResource | - | Blog | Posts | custom | post.viewAny post.view post.create post.update post.delete post.restore post.restoreAny post.forceDelete post.forceDeleteAny post.publish',
        'resource | admin | RoleResource | - | - | Roles | none | laravel-permission.role.viewAny laravel-permission.role.view laravel-permission.role.create laravel-permission.role.update laravel-permission.role.delete laravel-permission.role.replicate',
        'resource | admin | MediaResource | - | - | Media | none | media.viewAny media.view media.create media.update media.delete media.deleteAny',
        'resource | admin | ThingResource | - | - | Things | none | thing.viewAny thing.view thing.create thing.update thing.delete thing.deleteAny',
        'page | admin | GeneralSettings | - | Settings | General Settings | - | general-settings.view general-settings.save',
        'page | admin | Reports | - | Reporting | Reports | - | reports.view',
        'widget | admin | RevenueChart | - | Dashboard | Revenue Chart | - | revenue-chart.view',
        'widget | admin | PostStats | - | Blog | Post statistics | - | post-stats.view',
        'resource | staff | PostResource | - | Blog | Posts | custom | post.viewAny post.view post.create post.update post.delete post.restore post.restoreAny post.forceDelete post.forceDeleteAny post.publish',
        'resource | staff | PostReviewResource | - | - | Posts | custom | post.viewAny post.view post.approve',
        'resource | staff | OrderItemResource | - | Shop | Order Items | none | shop.order-item.viewAny shop.order-item.view shop.order-item.create shop.order-item.update shop.order-item.delete shop.order-item.deleteAny',
        'resource | staff | EntryResource | audit | Help (audit) | Entries | custom | audit.entry.viewAny audit.entry.view audit.entry.create audit.entry.update audit.entry.delete audit.entry.deleteAny',
        'resource | staff | UserResource | audit | audit | Users | none | fixtures.user.viewAny fixtures.user.view fixtures.user.create fixtures.user.update fixtures.user.delete fixtures.user.deleteAny',
        'resource | staff | OrderResource | - | - | Orders | policy | order.viewAny order.view order.create order.update order.delete order.deleteAny',
        'page | staff | SalesReport | - | - | Sales Report | - | reports.sales-report.view',
        'page | staff | Timeline | audit | audit | Timeline | - | audit.timeline.view',
        'widget | staff | PostStats | - | Blog | Post statistics | - | post-stats.view',
        'widget | staff | EntryCount | audit | Help (audit) | Entries | - | audit.entry-count.view',
    ]);
});

it('returns every key of those panels once, the custom ones last', function (): void {
    finProtectorWholePanel();

    $keys = FinProtector::keys();

    expect($keys)->toHaveCount(63)
        ->and(array_unique($keys))->toHaveCount(63)
        ->and(array_slice($keys, -2))->toBe(['acme.purge', 'acme.export'])
        ->and(array_values(array_filter($keys, fn (string $key): bool => str_starts_with($key, 'audit.'))))->toBe([
            'audit.entry.viewAny', 'audit.entry.view', 'audit.entry.create', 'audit.entry.update', 'audit.entry.delete', 'audit.entry.deleteAny',
            'audit.timeline.view', 'audit.entry-count.view',
        ])
        ->and(FinProtector::collisions())->toBe([])
        ->and(FinProtector::findings())->toHaveCount(2);
});

it('returns the same table with the host\'s settings applied on top', function (): void {
    finProtectorWholePanel();
    config()->set('fin-protector.keys', ['format' => '{ability}:{folders}.{model}', 'case' => 'snake']);
    config()->set('fin-protector.exclude', [UserResource::class, 'acme.export']);
    config()->set('fin-protector.overrides', [
        Timeline::class => ['group' => 'Reporting', 'label' => 'Audit timeline', 'keys' => ['view' => 'view-audit-log']],
        OrderItemResource::class => ['except' => ['deleteAny'], 'add' => ['refund' => 'Refund a line']],
        EntryResource::class => ['key' => 'audit-entry'],
    ]);

    $rows = array_values(array_filter(finProtectorWholeRows(), fn (string $row): bool => str_contains($row, '| staff |')));

    expect($rows)->toBe([
        'resource | staff | PostResource | - | Blog | Posts | custom | viewAny:post view:post create:post update:post delete:post restore:post restoreAny:post forceDelete:post forceDeleteAny:post publish:post',
        'resource | staff | PostReviewResource | - | - | Posts | custom | viewAny:post view:post approve:post',
        'resource | staff | OrderItemResource | - | Shop | Order Items | none | viewAny:shop.order_item view:shop.order_item create:shop.order_item update:shop.order_item delete:shop.order_item refund:shop.order_item',
        'resource | staff | EntryResource | audit | Help (audit) | Entries | custom | viewAny:audit-entry view:audit-entry create:audit-entry update:audit-entry delete:audit-entry deleteAny:audit-entry',
        'resource | staff | OrderResource | - | - | Orders | custom | viewAny:order view:order create:order update:order delete:order deleteAny:order',
        'page | staff | SalesReport | - | - | Sales Report | - | view:reports.sales_report',
        'page | staff | Timeline | audit | Reporting | Audit timeline | - | view-audit-log',
        'widget | staff | PostStats | - | Blog | Post statistics | - | view:post_stats',
        'widget | staff | EntryCount | audit | Help (audit) | Entries | - | view:audit.entry_count',
    ])
        ->and(FinProtector::find('refund:shop.order_item')->label)->toBe('Refund a line')
        ->and(FinProtector::find('acme.export'))->toBeNull()
        ->and(FinProtector::find('acme.purge'))->not->toBeNull();
});

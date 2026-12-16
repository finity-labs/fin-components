<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Resources\ResourceConfiguration;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\WidgetConfiguration;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Pages\AuditLog;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Widgets\StorageUsage;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\Pages\GeneralSettings;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\SettingsCluster;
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
 * What Filament hands back for the two test panels. Discovery is built on
 * these facts, so a Filament release that changes one fails here first.
 *
 * @param  array<ResourceConfiguration>  $configurations
 *
 * @return array<class-string, list<string>>
 */
function finProtectorConfiguredResources(array $configurations): array
{
    $keys = [];

    foreach ($configurations as $configuration) {
        $keys[$configuration->getResource()][] = $configuration->getKey();
    }

    return $keys;
}

it('registers two panels and keeps admin the default', function (): void {
    expect(array_keys(Filament::getPanels()))->toBe(['admin', 'staff'])
        ->and(Filament::getDefaultPanel()->getId())->toBe('admin');
});

it('keeps a resource registered only as a configuration out of the plain list', function (): void {
    $admin = Filament::getPanel('admin');
    $staff = Filament::getPanel('staff');

    expect(array_values($admin->getResources()))->toEqualCanonicalizing([PostResource::class, RoleResource::class, MediaResource::class])
        ->and(finProtectorConfiguredResources($admin->getResourceConfigurations()))->toBe([ThingResource::class => ['archive']])
        ->and(array_values($staff->getResources()))->toEqualCanonicalizing([PostResource::class, PostReviewResource::class])
        ->and(finProtectorConfiguredResources($staff->getResourceConfigurations()))->toBe([OrderResource::class => ['open', 'closed']]);
});

it('keeps a page registered only as a configuration out of the plain list, and lists a cluster and its pages with the rest', function (): void {
    $admin = Filament::getPanel('admin');
    $configurations = $admin->getPageConfigurations();

    expect(array_values($admin->getPages()))->toEqualCanonicalizing([Dashboard::class, GeneralSettings::class, SettingsCluster::class, AuditLog::class])
        ->and(array_values($admin->getClusters()))->toBe([SettingsCluster::class])
        ->and($configurations)->toHaveCount(1)
        ->and($configurations[0]->getPage())->toBe(Reports::class)
        ->and($configurations[0]->getKey())->toBe('monthly')
        ->and(array_values(Filament::getPanel('staff')->getPages()))->toBe([Dashboard::class])
        ->and(Filament::getPanel('staff')->getPageConfigurations())->toBe([]);
});

it('mixes widget classes and widget configurations in one list', function (): void {
    $widgets = Filament::getPanel('admin')->getWidgets();
    $configured = array_values(array_filter($widgets, fn (mixed $widget): bool => $widget instanceof WidgetConfiguration));

    expect(array_values(array_filter($widgets, 'is_string')))->toEqualCanonicalizing([AccountWidget::class, RevenueChart::class])
        ->and($configured)->toHaveCount(1)
        ->and($configured[0]->widget)->toBe(StorageUsage::class)
        ->and($configured[0]->getProperties())->toBe(['disk' => 'public'])
        ->and(Filament::getPanel('staff')->getWidgets())->toBe([]);
});

it('keeps the pages and widgets of a resource off every panel list', function (): void {
    $pages = array_map(fn (mixed $registration): string => $registration->getPage(), PostResource::getPages());

    expect($pages)->toBe(['index' => ListPosts::class, 'analytics' => PostAnalytics::class])
        ->and(PostResource::getWidgets())->toBe([PostStats::class]);

    foreach (Filament::getPanels() as $panel) {
        expect($panel->getPages())->not->toContain(PostAnalytics::class)
            ->and($panel->getWidgets())->not->toContain(PostStats::class);
    }
});

it('carries the third-party plugin on the admin panel only', function (): void {
    expect(array_keys(Filament::getPanel('admin')->getPlugins()))->toBe(['fin-protector', 'acme'])
        ->and(Filament::getPanel('staff')->getPlugins())->toBe([]);
});

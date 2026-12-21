<?php

declare(strict_types=1);

use Acme\Audit\Pages\Timeline;
use Acme\Audit\Resources\Entries\EntryResource;
use Acme\Audit\Resources\Entries\UserResource;
use Acme\Audit\Widgets\EntryCount;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Contracts\ResolvesGroups;
use FinityLabs\FinProtector\Registry\GroupResolver;
use FinityLabs\FinProtector\Registry\PanelContext;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\Pages\GeneralSettings;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\GroupedClusterPage;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\TranslatedGroupResource;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\UnusualResource;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Shop\OrderItems\OrderItemResource;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;

/**
 * What the package's own group resolver answers for one class on one panel,
 * asked the way the registry asks: with that panel current.
 */
function finProtectorGroupOf(string $class, string $panel): ?string
{
    $entity = finProtectorEntity(finProtectorDiscover(), $class, $panel);

    return app(PanelContext::class)->within(Filament::getPanel($panel), fn (): ?string => app(GroupResolver::class)->group($entity));
}

it('groups an entry where Filament\'s navigation puts its class', function (): void {
    Filament::getPanel('staff')->resources([OrderItemResource::class, UnusualResource::class])->pages([SalesReport::class]);

    expect(finProtectorGroupOf(PostResource::class, 'admin'))->toBe('Blog')
        ->and(finProtectorGroupOf(OrderItemResource::class, 'staff'))->toBe('Shop')
        ->and(finProtectorGroupOf(OrderResource::class, 'staff'))->toBeNull()
        ->and(finProtectorGroupOf(SalesReport::class, 'staff'))->toBeNull()
        ->and(finProtectorGroupOf(GeneralSettings::class, 'admin'))->toBe('Settings')
        ->and(finProtectorGroupOf(UnusualResource::class, 'staff'))->toBe('Warehouse')
        ->and(finProtectorGroupOf(Reports::class, 'admin'))->toBe('Reporting');
});

it('translates a navigation group that is a translation key', function (): void {
    app('translator')->addLines(['permissions.stock' => 'Stock room'], 'en');
    Filament::getPanel('staff')->resources([TranslatedGroupResource::class]);

    expect(finProtectorGroupOf(TranslatedGroupResource::class, 'staff'))->toBe('Stock room');
});

it('groups a class in a cluster by its own navigation group when it has one', function (): void {
    Filament::getPanel('staff')->pages([GroupedClusterPage::class]);

    expect(finProtectorGroupOf(GroupedClusterPage::class, 'staff'))->toBe('Finance')
        ->and(finProtectorGroupOf(GeneralSettings::class, 'admin'))->toBe('Settings');
});

it('puts a widget under Filament\'s word for the dashboard, unless a group is declared for it', function (): void {
    expect(finProtectorGroupOf(RevenueChart::class, 'admin'))->toBe('Dashboard')
        ->and(finProtectorGroupOf(PostStats::class, 'admin'))->toBe('Dashboard');

    config()->set('fin-protector.overrides', [PostStats::class => ['group' => 'Numbers']]);

    expect(finProtectorGroupOf(PostStats::class, 'admin'))->toBe('Numbers');
});

it('puts a class the app does not own in its navigation group as the app\'s own, with no package\'s name in it', function (): void {
    Filament::getPanel('staff')->resources([EntryResource::class, UserResource::class])->pages([Timeline::class])->widgets([EntryCount::class]);
    config()->set('fin-protector.overrides', [Timeline::class => [], UserResource::class => ['group' => 'People']]);

    expect(finProtectorGroupOf(EntryResource::class, 'staff'))->toBe('Help')
        ->and(finProtectorGroupOf(Timeline::class, 'staff'))->toBeNull()
        ->and(finProtectorGroupOf(EntryCount::class, 'staff'))->toBe('Dashboard')
        ->and(finProtectorGroupOf(UserResource::class, 'staff'))->toBe('People')
        ->and(finProtectorGroupOf(MediaResource::class, 'admin'))->toBeNull();
});

it('translates a declared group, and keeps it as written when the translator does not hand back a string', function (): void {
    app('translator')->addLines(['permissions.blog' => 'Blog posts'], 'en');
    config()->set('fin-protector.overrides', [PostResource::class => ['group' => 'permissions.blog'], OrderResource::class => ['group' => 'validation']]);

    expect(finProtectorGroupOf(PostResource::class, 'admin'))->toBe('Blog posts')
        ->and(finProtectorGroupOf(OrderResource::class, 'staff'))->toBe('validation');
});

it('is a final class behind the contract a host\'s class implements', function (): void {
    expect(app(GroupResolver::class))->toBeInstanceOf(ResolvesGroups::class)
        ->and((new ReflectionClass(GroupResolver::class))->isFinal())->toBeTrue();
});

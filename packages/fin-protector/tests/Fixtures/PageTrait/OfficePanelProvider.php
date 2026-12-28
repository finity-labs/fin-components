<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\ChildOfRuled;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\FirstOfShared;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\HandGuardedPage;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\HandPage;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\Home;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\HubCluster;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\InsideClosed;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\InsideOpen;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\OpenPage;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\OwnHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\Payroll;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SecondOfShared;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\StrictPage;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\ThingsResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitPageResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\ChildOfRuledStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\ClosedStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\FooterStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\LazyStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\OpenStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\StrictStats;

/**
 * The panel the pages and widgets with the trait are on. It is not the
 * app's default panel, and its roles screen has the package's own policy.
 */
final class OfficePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('office')
            ->path('office')
            ->login()
            ->pages([
                Home::class,
                SalesReport::class,
                OpenPage::class,
                HandPage::class,
                HandGuardedPage::class,
                StrictPage::class,
                ChildOfRuled::class,
                FirstOfShared::class,
                SecondOfShared::class,
                HubCluster::class,
                InsideOpen::class,
                InsideClosed::class,
                OwnHelper::class,
                Payroll::class,
            ])
            ->widgets([ClosedStats::class, OpenStats::class, FooterStats::class, LazyStats::class, StrictStats::class, ChildOfRuledStats::class])
            ->resources([ThingsResource::class, TraitResource::class, TraitPageResource::class])
            ->plugin(FinProtectorPlugin::make()->registerRolePolicy())
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

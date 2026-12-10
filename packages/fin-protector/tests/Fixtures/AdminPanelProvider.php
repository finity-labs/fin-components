<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Widgets\AccountWidget;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\AcmePlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;

final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->pages([Dashboard::class, Reports::make('monthly')])
            ->resources([ThingResource::make('archive'), PostResource::class])
            ->widgets([AccountWidget::class, RevenueChart::class])
            ->discoverClusters(in: __DIR__.'/Clusters', for: __NAMESPACE__.'\\Clusters')
            ->plugin(FinProtectorPlugin::make())
            ->plugin(AcmePlugin::make())
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

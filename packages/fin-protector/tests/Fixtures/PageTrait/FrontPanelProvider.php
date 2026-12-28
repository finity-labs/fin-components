<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\FrontDashboard;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;

/**
 * A panel whose closed dashboard is at its root.
 */
final class FrontPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('front')
            ->path('front')
            ->login()
            ->pages([FrontDashboard::class, SalesReport::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;

/**
 * One of the pages again, on a guard and a user model of its own.
 */
final class BackofficePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('backoffice')
            ->path('backoffice')
            ->login()
            ->authGuard('backoffice')
            ->pages([Dashboard::class, SalesReport::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

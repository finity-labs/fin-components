<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\AsideDashboard;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;

/**
 * A panel whose closed dashboard is not at its root.
 */
final class AsidePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('aside')
            ->path('aside')
            ->login()
            ->pages([AsideDashboard::class, SalesReport::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

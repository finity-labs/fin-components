<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * A panel on a second guard that reads the same user model, without the plugin.
 */
final class BackPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('back-desk')
            ->path('back')
            ->login()
            ->authGuard('backoffice')
            ->pages([Dashboard::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

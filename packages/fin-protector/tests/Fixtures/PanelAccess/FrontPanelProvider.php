<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;

/**
 * A panel on the default guard, with the plugin.
 */
final class FrontPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('front')
            ->path('front')
            ->login()
            ->passwordReset()
            ->pages([Dashboard::class])
            ->plugin(FinProtectorPlugin::make())
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

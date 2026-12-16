<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;

/**
 * The roles screen on a panel whose guard is not the app's default.
 */
final class OfficePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('office')
            ->path('office')
            ->authGuard('backoffice')
            ->plugin(FinProtectorPlugin::make())
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

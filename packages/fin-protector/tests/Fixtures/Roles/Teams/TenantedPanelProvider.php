<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Teams;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;

/**
 * A panel with Filament's own tenancy, on an app where spatie's teams are off.
 */
final class TenantedPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('tenanted')
            ->path('tenanted')
            ->tenant(Team::class)
            ->plugin(FinProtectorPlugin::make())
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

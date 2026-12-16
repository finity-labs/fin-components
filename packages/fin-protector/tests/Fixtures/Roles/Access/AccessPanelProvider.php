<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Access;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;

/**
 * A panel that holds the roles screen and nothing else that asks a policy,
 * so strict authorization can be switched on for it.
 */
final class AccessPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('access')
            ->path('access')
            ->login()
            ->pages([Dashboard::class])
            ->plugin(FinProtectorPlugin::make())
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

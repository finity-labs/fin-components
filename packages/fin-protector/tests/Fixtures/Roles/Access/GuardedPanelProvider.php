<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Access;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;

/**
 * The roles screen with the shipped policy switched on.
 */
final class GuardedPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('guarded')
            ->path('guarded')
            ->login()
            ->pages([Dashboard::class])
            ->plugin(FinProtectorPlugin::make()->registerRolePolicy())
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

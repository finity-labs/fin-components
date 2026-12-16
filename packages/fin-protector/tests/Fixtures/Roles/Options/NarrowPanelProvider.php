<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Options;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;

/**
 * A panel whose plugin names the host's own role screen.
 */
final class NarrowPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('narrow')
            ->path('narrow')
            ->plugin(FinProtectorPlugin::make()->roleResource(NarrowRoleResource::class)->registerRolePolicy())
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

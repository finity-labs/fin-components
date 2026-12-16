<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Options;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;

/**
 * A panel whose plugin is handed a resource that does not extend the package's.
 */
final class WrongPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('wrong')
            ->path('wrong')
            ->plugin(FinProtectorPlugin::make()->roleResource(ThingResource::class))
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

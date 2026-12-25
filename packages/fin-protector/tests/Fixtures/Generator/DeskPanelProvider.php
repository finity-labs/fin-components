<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Generator;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * The default panel of the generator's tests, on the web guard. It carries
 * no plugin, no resource and no page: a test puts on it what its host tree
 * holds, so no target is ever worked out for a fixture of the package.
 */
final class DeskPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('desk')
            ->path('desk')
            ->authGuard('web')
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

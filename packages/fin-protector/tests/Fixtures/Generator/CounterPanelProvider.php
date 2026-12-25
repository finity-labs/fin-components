<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Generator;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * The second panel of the generator's tests, on a guard of its own, so a
 * test can give the two panels two user classes. It carries no plugin, no
 * resource and no page either.
 */
final class CounterPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('counter')
            ->path('counter')
            ->authGuard('counter')
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

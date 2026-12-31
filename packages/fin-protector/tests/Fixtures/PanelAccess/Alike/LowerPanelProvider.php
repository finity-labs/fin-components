<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Alike;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * An id with an underscore. The key settings build the same access key for it as for the
 * other panel of this folder.
 */
final class LowerPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('my_panel')
            ->path('my-lower')
            ->login()
            ->pages([Dashboard::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

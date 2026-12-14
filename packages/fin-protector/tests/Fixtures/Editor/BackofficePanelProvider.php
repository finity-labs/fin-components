<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Editor;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Shop\OrderItems\OrderItemResource;

/**
 * A panel on a guard of its own: a web role is never offered its rows.
 */
final class BackofficePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('backoffice')
            ->path('backoffice')
            ->authGuard('backoffice')
            ->resources([OrderItemResource::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

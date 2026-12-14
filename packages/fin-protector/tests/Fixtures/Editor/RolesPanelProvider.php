<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Editor;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * Holds the test-only role form. On the web guard, like admin and staff.
 */
final class RolesPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('roles')
            ->path('roles')
            ->resources([RoleFormResource::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

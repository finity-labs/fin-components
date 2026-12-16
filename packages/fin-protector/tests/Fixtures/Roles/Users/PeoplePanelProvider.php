<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Users;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * A panel with a user form and without the plugin: the select falls back on
 * the package's own role resource.
 */
final class PeoplePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('people')
            ->path('people')
            ->resources([UserResource::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

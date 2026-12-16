<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Users;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Options\NarrowRoleResource;

/**
 * The same user form on a panel whose plugin names a host's own role
 * resource, which keeps one role out of sight.
 */
final class NarrowedPeoplePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('narrowed')
            ->path('narrowed')
            ->plugin(FinProtectorPlugin::make()->roleResource(NarrowRoleResource::class))
            ->resources([UserResource::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

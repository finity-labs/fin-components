<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Teams;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\UserResource;

/**
 * A panel of a host that runs roles per team through its own class, with
 * its user form.
 */
final class TeamedPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('teamed')
            ->path('teamed')
            ->plugin(FinProtectorPlugin::make()->roleResource(TeamRoleResource::class))
            ->resources([UserResource::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

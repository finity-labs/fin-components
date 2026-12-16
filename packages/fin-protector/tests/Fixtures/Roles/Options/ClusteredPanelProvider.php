<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Options;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;

/**
 * A panel whose plugin puts the roles screen into the host's cluster.
 */
final class ClusteredPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('clustered')
            ->path('clustered')
            ->pages([AccessCluster::class])
            ->plugin(FinProtectorPlugin::make()->cluster(AccessCluster::class))
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

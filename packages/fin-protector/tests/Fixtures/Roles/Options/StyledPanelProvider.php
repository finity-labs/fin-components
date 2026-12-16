<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Options;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;

/**
 * A panel whose plugin sets every option but the cluster and the class.
 */
final class StyledPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('styled')
            ->path('styled')
            ->plugin(
                FinProtectorPlugin::make()
                    ->navigationLabel('Staff ranks')
                    ->navigationIcon('heroicon-o-key')
                    ->navigationGroup('Access')
                    ->navigationSort(7)
                    ->modelLabel('rank')
                    ->pluralModelLabel('ranks')
                    ->slug('ranks'),
            )
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

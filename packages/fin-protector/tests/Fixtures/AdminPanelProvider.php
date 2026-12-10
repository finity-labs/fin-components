<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;

final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->pages([Dashboard::class])
            ->resources([ThingResource::make('archive')])
            ->plugin(FinProtectorPlugin::make())
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

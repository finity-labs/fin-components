<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;

/**
 * The second panel. It carries no plugin: discovery reads every panel.
 */
final class StaffPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('staff')
            ->path('staff')
            ->pages([Dashboard::class])
            ->resources([PostResource::class, OrderResource::make('open'), OrderResource::make('closed')])
            ->discoverResources(in: __DIR__.'/Staff/Resources', for: __NAMESPACE__.'\\Staff\\Resources')
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

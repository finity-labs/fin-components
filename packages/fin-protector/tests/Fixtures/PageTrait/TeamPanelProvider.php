<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\ClosedTenantProfile;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\ClosedTenantRegistration;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;

/**
 * A panel with tenants, on a guard and a user model of its own.
 */
final class TeamPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('team')
            ->path('team')
            ->login()
            ->authGuard('members')
            ->tenant(Thing::class)
            ->tenantRegistration(ClosedTenantRegistration::class)
            ->tenantProfile(ClosedTenantProfile::class)
            ->pages([Dashboard::class, SalesReport::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

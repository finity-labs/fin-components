<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\ClosedLogin;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\ClosedProfile;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\ClosedRegistration;

/**
 * A panel whose own pages around the sign-in have the trait.
 */
final class DoorPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('door')
            ->path('door')
            ->login(ClosedLogin::class)
            ->registration(ClosedRegistration::class)
            ->profile(ClosedProfile::class)
            ->pages([Dashboard::class])
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class]);
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\AsidePanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\DoorPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\FrontPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\PlainComponent;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\TeamMember;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\TeamPanelProvider;

/**
 * The HTTP harness with the places the trait is seldom put: a panel whose
 * own login, registration and profile have it (door), one with tenants
 * (team), two with a closed dashboard (front, aside), and three addresses of
 * the app's own outside every panel, written as a routes file writes them.
 */
class PlacesTestCase extends HttpTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), DoorPanelProvider::class, TeamPanelProvider::class, FrontPanelProvider::class, AsidePanelProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.guards.members', ['driver' => 'session', 'provider' => 'members']);
        $app['config']->set('auth.providers.members', ['driver' => 'eloquent', 'model' => TeamMember::class]);
        $app['config']->set('livewire.component_layout', 'page-trait::layout');
    }

    protected function defineWebRoutes($router): void
    {
        $router->get('/export', static fn (): string => 'exported')->can(SalesReport::permissionKey('export'));
        $router->get('/may-see-sales', static fn (): string => SalesReport::hasPermission() ? 'yes' : 'no');
        $router->get('/plain', PlainComponent::class);
    }
}

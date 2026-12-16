<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\AdminPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\SoloPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\StaffPanelProvider;

/**
 * An app with one panel, whose guard is not the app's default guard. Only
 * here can the panel's guard and spatie's default guard be told apart when
 * the form has no guard field.
 */
class OneGuardTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            ...array_values(array_diff(parent::getPackageProviders($app), [AdminPanelProvider::class, StaffPanelProvider::class])),
            SoloPanelProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.guards.backoffice', ['driver' => 'session', 'provider' => 'users']);
    }
}

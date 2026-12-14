<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\Editor\BackofficePanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RolesPanelProvider;

/**
 * The harness for the role form: the two panels of the plain harness, a
 * third that carries a test-only role resource with real create and edit
 * pages, and a fourth on a guard of its own. The package itself ships no
 * role resource in this phase.
 */
class EditorTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), RolesPanelProvider::class, BackofficePanelProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.guards.backoffice', ['driver' => 'session', 'provider' => 'users']);
    }
}

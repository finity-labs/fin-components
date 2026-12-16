<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\Editor\BackofficePanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RolesPanelProvider;

/**
 * The harness for the role form: the two panels of the plain harness, a
 * third that carries a test-only role resource with real create and edit
 * pages, whose field a test can configure, and a fourth on a guard of its
 * own. The package's own role resource is on the admin panel, where the
 * plugin puts it.
 */
class EditorTestCase extends TestCase
{
    /**
     * What one test changed on the role form's field is a static, so it is
     * put back here and no test file has to remember it.
     */
    protected function setUp(): void
    {
        RoleFormResource::$configureField = null;

        parent::setUp();
    }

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

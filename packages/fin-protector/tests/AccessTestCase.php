<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\Roles\Access\AccessPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Access\GuardedPanelProvider;

/**
 * The plain harness and one more panel that carries only the roles screen.
 */
class AccessTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), AccessPanelProvider::class, GuardedPanelProvider::class];
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\Roles\OfficePanelProvider;

/**
 * The editor's harness, whose panels use two guards, with the roles screen
 * on a panel of the second guard too.
 */
class RolesTestCase extends EditorTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), OfficePanelProvider::class];
    }
}

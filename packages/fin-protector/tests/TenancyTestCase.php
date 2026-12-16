<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\Roles\Teams\TenantedPanelProvider;

/**
 * The editor's harness with one more panel that has Filament's own tenancy
 * (tenanted). spatie's teams are off.
 */
class TenancyTestCase extends EditorTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), TenantedPanelProvider::class];
    }
}

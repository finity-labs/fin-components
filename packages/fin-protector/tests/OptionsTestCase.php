<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\Roles\Options\ClusteredPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Options\NarrowPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Options\StyledPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Options\WrongPanelProvider;

/**
 * The editor's harness with four more panels on the web guard, one for each
 * way a host shapes the roles screen: the options (styled), a cluster
 * (clustered), a class of its own (narrow), and a class that is none (wrong).
 */
class OptionsTestCase extends EditorTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), StyledPanelProvider::class, ClusteredPanelProvider::class, NarrowPanelProvider::class, WrongPanelProvider::class];
    }
}

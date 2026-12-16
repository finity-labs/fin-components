<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\Roles\Admin;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\NarrowedPeoplePanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\PeoplePanelProvider;

/**
 * The editor's harness with a host's own user form on two more panels, one
 * without the plugin (people) and one whose plugin names a role resource
 * that hides a role (narrowed). The second guard has a user model of its
 * own here, so the user of the form signs in on one guard only.
 */
class SelectTestCase extends EditorTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), PeoplePanelProvider::class, NarrowedPeoplePanelProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.admins', ['driver' => 'eloquent', 'model' => Admin::class]);
        $app['config']->set('auth.guards.backoffice', ['driver' => 'session', 'provider' => 'admins']);
    }
}

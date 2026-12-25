<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Commands\GenerateCommand;
use FinityLabs\FinProtector\Tests\Fixtures\AdminPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\CounterPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\DeskPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\StaffPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\User;

/**
 * The harness of the generator's tests. Its two panels carry none of the
 * package's fixture resources: desk, the default, on the web guard, and
 * counter on a guard and a user provider of its own, which a test points at
 * another user class when it needs two.
 *
 * What a test needs of a host (models, resources, policies) it writes into
 * a host tree in the system's temporary folder. Every tree a test made is
 * removed when the test ends, whether it passed or not.
 */
class GeneratorTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            ...array_values(array_diff(parent::getPackageProviders($app), [AdminPanelProvider::class, StaffPanelProvider::class])),
            DeskPanelProvider::class,
            CounterPanelProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.guards.counter', ['driver' => 'session', 'provider' => 'counter-users']);
        $app['config']->set('auth.providers.counter-users', ['driver' => 'eloquent', 'model' => User::class]);
    }

    protected function tearDown(): void
    {
        try {
            HostTree::removeAll();
        } finally {
            // The switch is a static of the class: a test that set it must not leave it set for the next one.
            GenerateCommand::prohibit(false);

            parent::tearDown();
        }
    }
}

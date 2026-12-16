<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\Roles\Teams\TeamedPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\PeoplePanelProvider;
use Illuminate\Database\Eloquent\Model;
use ReflectionProperty;

/**
 * The editor's harness on an app that has spatie's teams feature on from the
 * start, so the tables have their team columns, with two more panels: one
 * whose plugin names a host's own role resource (teamed) and one with a
 * user form and no plugin (people). The teamed panel has the user form too.
 */
class TeamsTestCase extends EditorTestCase
{
    protected function setUp(): void
    {
        // A server's tables are made once for the whole run, by a harness that has no teams.
        if (self::onMysql()) {
            $this->markTestSkipped('The teams harness needs tables with team columns. The MySQL run makes its tables once, without them.');
        }

        self::forgetColumns();

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        self::forgetColumns();
    }

    /**
     * Eloquent remembers which columns a model's table has for as long as
     * the process lives, to decide what create() may fill. The tables of
     * the other harnesses have no team column, so a role made here would
     * lose its team in silence. An app's tables do not change between two
     * requests, so this is a matter of the test run only.
     */
    private static function forgetColumns(): void
    {
        (new ReflectionProperty(Model::class, 'guardableColumns'))->setValue(null, []);
    }

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), TeamedPanelProvider::class, PeoplePanelProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('permission.teams', true);
    }
}

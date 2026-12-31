<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Panel;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use FinityLabs\FinProtector\FinProtectorServiceProvider;
use FinityLabs\FinProtector\Tests\Fixtures\AdminPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\StaffPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportDisablingBackButtonCache\SupportDisablingBackButtonCache;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Permission\PermissionServiceProvider;

/**
 * Package test harness: two real Filament panels on the web guard (admin, the
 * default, carrying the plugin; staff, without it), over in-memory SQLite with
 * a users table, the probe model's table and the permission tables of
 * whichever spatie major is installed. Filament before Livewire, as every
 * fin-* harness does (Filament rebinds Livewire's DataStore; Livewire's own
 * registration must come last).
 */
class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            SchemasServiceProvider::class,
            InfolistsServiceProvider::class,
            TablesServiceProvider::class,
            FilamentServiceProvider::class,
            FormsServiceProvider::class,
            NotificationsServiceProvider::class,
            WidgetsServiceProvider::class,
            LivewireServiceProvider::class,
            PermissionServiceProvider::class,
            FinProtectorServiceProvider::class,
            AdminPanelProvider::class,
            StaffPanelProvider::class,
        ];
    }

    /**
     * The tests of the phases before panel access see the panels as they saw
     * them: no panel asks for a permission, unless a test case says it does.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->panelsAskForAccess()) {
            config(['fin-protector.panels' => array_map(static fn (): array => ['access' => false], Filament::getPanels())]);
        }
    }

    /**
     * Whether this test case leaves the panels as an app finds them: each
     * asking for its built access permission.
     */
    protected function panelsAskForAccess(): bool
    {
        return false;
    }

    /**
     * A redirecting component leaves Livewire's back-button-cache static set
     * for the next request in the process, so it is cleared as each test app
     * boots.
     */
    protected function defineEnvironment($app): void
    {
        if (class_exists(SupportDisablingBackButtonCache::class)) {
            SupportDisablingBackButtonCache::$disableBackButtonCache = false;
        }

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', self::onMysql() ? [
            'driver' => 'mysql',
            'host' => getenv('FIN_PROTECTOR_TEST_DB_HOST') ?: '127.0.0.1',
            'port' => getenv('FIN_PROTECTOR_TEST_DB_PORT') ?: '3306',
            'database' => self::mysqlDatabase(),
            'username' => getenv('FIN_PROTECTOR_TEST_DB_USERNAME') ?: 'root',
            'password' => getenv('FIN_PROTECTOR_TEST_DB_PASSWORD') ?: '',
            'charset' => 'utf8mb4',
            'collation' => getenv('FIN_PROTECTOR_TEST_DB_COLLATION') ?: 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ] : [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('auth.providers.users.model', User::class);
    }

    /**
     * The permission tables come from spatie's own stub, which sits at the
     * same path in 6, 7 and 8 and is never run for us.
     */
    protected function defineDatabaseMigrations(): void
    {
        if (self::onMysql()) {
            $this->prepareMysql();

            return;
        }

        $this->createTables();
    }

    /**
     * The run is on in-memory SQLite unless FIN_PROTECTOR_TEST_DB says mysql.
     */
    protected static function onMysql(): bool
    {
        return getenv('FIN_PROTECTOR_TEST_DB') === 'mysql';
    }

    /**
     * Every test drops the tables it does not know and empties the rest, so
     * the run takes only a database that is plainly this package's own: one
     * whose name starts with fin_protector_ and ends in _test. Another
     * project's test database on the same server ends in _test as well.
     */
    protected static function mysqlDatabase(): string
    {
        $database = getenv('FIN_PROTECTOR_TEST_DB_DATABASE') ?: 'fin_protector_test';

        if (! str_starts_with($database, 'fin_protector_') || ! str_ends_with($database, '_test')) {
            throw new \RuntimeException('The MySQL run drops and empties tables before each test, so it only runs on a database of its own, whose name starts with fin_protector_ and ends in _test. Given: '.$database);
        }

        return $database;
    }

    /**
     * A server keeps its tables between tests, where in-memory SQLite
     * starts empty. The tables are created once, by whichever test finds
     * none, and emptied before each test. Emptying a table that counts its
     * ids costs the server a write to disk, so only a table whose counter
     * moved is truncated. A table one test made beyond the seven is
     * dropped, so the next test that makes it can.
     *
     * The switch is for MySQL 8.0 and later. The first statement sets a
     * variable that MariaDB and MySQL 5.7 do not have, so on such a server
     * every test stops there with the server's own error, before a table is
     * touched.
     */
    private function prepareMysql(): void
    {
        $counted = ['users', 'things', 'permissions', 'roles'];
        $links = ['model_has_permissions', 'model_has_roles', 'role_has_permissions'];

        // The server answers this from figures it keeps for a day unless told otherwise.
        DB::statement('SET SESSION information_schema_stats_expiry = 0');

        $counters = [];

        foreach (DB::select('select TABLE_NAME as name, AUTO_INCREMENT as next from information_schema.TABLES where TABLE_SCHEMA = ?', [self::mysqlDatabase()]) as $table) {
            $counters[$table->name] = $table->next;
        }

        Schema::disableForeignKeyConstraints();

        foreach (array_diff(array_keys($counters), $counted, $links) as $extra) {
            Schema::drop($extra);
        }

        if (array_diff([...$counted, ...$links], array_keys($counters)) !== []) {
            // Half a set of tables is what a run that was stopped while it created them leaves.
            foreach (array_intersect([...$counted, ...$links], array_keys($counters)) as $table) {
                Schema::drop($table);
            }

            $this->createTables();
        } else {
            foreach ($counted as $table) {
                if ((int) $counters[$table] > 1) {
                    DB::table($table)->truncate();
                }
            }

            foreach ($links as $table) {
                DB::table($table)->delete();
            }
        }

        Schema::enableForeignKeyConstraints();
    }

    private function createTables(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('things', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        (include dirname(__DIR__).'/vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    }

    /**
     * Make $id the current, serving panel and sign $user in on its guard.
     */
    protected function usesPanel(string $id, ?Authenticatable $user = null): Panel
    {
        $panel = Filament::getPanel($id);

        Filament::setCurrentPanel($panel);
        Filament::setServingStatus();
        Filament::bootCurrentPanel();

        if ($user !== null) {
            $this->actingAs($user, $panel->getAuthGuard());
        }

        return $panel;
    }
}

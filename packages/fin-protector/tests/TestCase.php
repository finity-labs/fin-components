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
        $app['config']->set('database.connections.testing', [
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

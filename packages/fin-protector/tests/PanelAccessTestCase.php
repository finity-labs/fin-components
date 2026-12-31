<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use Filament\Facades\Filament;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\BackPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\FrontPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Member;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Two more panels, front on the default guard with the plugin and back-desk
 * on a guard of its own without it, and one user model for both guards.
 * The panels are left as an app finds them: each asks for its built access
 * permission. Every answer is asked over real HTTP: a posted login, then a
 * page inside.
 */
class PanelAccessTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), FrontPanelProvider::class, BackPanelProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('auth.providers.users.model', Member::class);
        $app['config']->set('auth.guards.backoffice', ['driver' => 'session', 'provider' => 'users']);
    }

    protected function panelsAskForAccess(): bool
    {
        return true;
    }

    /**
     * Starts the next request as a new one: nothing of the last one's
     * scoped instances, guards or Livewire state is carried over.
     */
    public function nextRequest(): static
    {
        app('livewire')->flushState();
        $this->app->forgetScopedInstances();
        Facade::clearResolvedInstances();
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /**
     * Makes another class the user model of both guards, from the next
     * request on.
     *
     * @param  class-string<Model>  $model
     */
    public function usesModel(string $model): static
    {
        config()->set('auth.providers.users.model', $model);

        return $this->nextRequest();
    }

    /**
     * Sets accessPermission() on the front panel's plugin.
     */
    public function frontOption(string|false|null $key): static
    {
        FinProtectorPlugin::on(Filament::getPanel('front'))?->accessPermission($key);

        return $this;
    }

    /**
     * A user with a password, and a role on each guard named that holds the
     * keys given for it.
     *
     * @param  array<string, list<string>>  $held  guard => keys
     */
    public function member(array $held = [], string $name = 'Member'): Model
    {
        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');
        $user = $model::query()->create(['name' => $name, 'email' => uniqid().'@example.test', 'password' => Hash::make('secret')]);

        foreach ($held as $guard => $keys) {
            $role = Role::create(['name' => 'role '.uniqid(), 'guard_name' => $guard]);

            foreach ($keys as $key) {
                $role->givePermissionTo(Permission::findOrCreate($key, $guard));
            }

            $user->roles()->attach($role);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    /**
     * Posts the panel's login form as a browser does, and returns the
     * answer of the update.
     */
    public function login(string $path, Model $user, string $password = 'secret'): TestResponse
    {
        $page = $this->nextRequest()->get($path.'/login')->assertOk();

        preg_match('/wire:snapshot="([^"]*)"/', (string) $page->getContent(), $found);

        if (! isset($found[1])) {
            throw new RuntimeException('The login page has no snapshot.');
        }

        return $this->nextRequest()->postJson(app('livewire')->getUpdateUri(), [
            '_token' => csrf_token(),
            'components' => [[
                'snapshot' => html_entity_decode($found[1], ENT_QUOTES),
                'updates' => ['data.email' => $user->getAttribute('email'), 'data.password' => $password],
                'calls' => [['method' => 'authenticate', 'params' => [], 'metadata' => []]],
            ]],
        ], ['X-Livewire' => '1']);
    }

    /**
     * What a posted login and then the panel's first page answer: [signed
     * in, status of the page]. A user the login turns away is [false, 302]:
     * not signed in, and the page sends to the login.
     *
     * @return array{0: bool, 1: int}
     */
    public function enter(string $path, string $guard, Model $user): array
    {
        // Whoever entered before in this test is signed out first.
        $this->app['session']->driver()->flush();

        $this->login($path, $user);

        $signedIn = $this->app['auth']->guard($guard)->check();
        $status = $this->nextRequest()->get($path)->getStatusCode();

        return [$signedIn, $status];
    }
}

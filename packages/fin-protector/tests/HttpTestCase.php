<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\BackofficePanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OfficePanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Officer;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Facade;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * The harness for what a request answers: a real get(), then an update
 * posted as the browser posts one, through every middleware of the panel.
 * Livewire::test() runs none of them, so a 403 seen there says nothing of a
 * request. It adds two panels: office on the web guard, and backoffice on a
 * guard and a user model of its own.
 */
class HttpTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), OfficePanelProvider::class, BackofficePanelProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('auth.guards.backoffice', ['driver' => 'session', 'provider' => 'officers']);
        $app['config']->set('auth.providers.officers', ['driver' => 'eloquent', 'model' => Officer::class]);
        $app['view']->addNamespace('page-trait', __DIR__.'/Fixtures/PageTrait/views');
    }

    /**
     * Drops what a new PHP process would not have, for a second request in
     * one test. Whoever is signed in is gone too, so a test signs in again.
     */
    public function nextRequest(): static
    {
        // Livewire remembers the last address whose middleware it ran and skips them there. The next update would have no panel and answer 404.
        app('livewire')->flushState();

        // The navigation is among them, and the facades hold on to what they once gave. The next page would show the first user's.
        $this->app->forgetScopedInstances();
        Facade::clearResolvedInstances();
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /**
     * The snapshot of the component of that class, as the page's HTML
     * carries it for the browser to send back.
     */
    public function snapshotOf(TestResponse $page, string $class): string
    {
        preg_match_all('/wire:snapshot="([^"]*)"/', (string) $page->getContent(), $found);
        $name = app('livewire.factory')->resolveComponentName($class);

        foreach ($found[1] as $snapshot) {
            $snapshot = html_entity_decode($snapshot, ENT_QUOTES);

            if ((json_decode($snapshot, true)['memo']['name'] ?? null) === $name) {
                return $snapshot;
            }
        }

        throw new RuntimeException('The page has no snapshot of '.$class);
    }

    /**
     * What the browser posts when it calls a method of a component, with the
     * fields that were filled in since the page came, by their path.
     *
     * @param  list<mixed>  $params
     * @param  array<string, mixed>  $updates
     */
    public function postUpdate(string $snapshot, string $method = '$refresh', array $params = [], array $updates = []): TestResponse
    {
        return $this->postJson(app('livewire')->getUpdateUri(), [
            '_token' => csrf_token(),
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => $updates,
                'calls' => [['method' => $method, 'params' => $params, 'metadata' => []]],
            ]],
        ], ['X-Livewire' => '1']);
    }

    /**
     * A new user with one role that holds these keys, or with no role at
     * all where none are given.
     *
     * @template TUser of Authenticatable
     *
     * @param  list<string>  $keys
     * @param  class-string<TUser>  $model
     *
     * @return TUser
     */
    public function holderOf(array $keys, string $guard = 'web', string $model = User::class): Authenticatable
    {
        $user = $model::create(['name' => 'Holder', 'email' => uniqid().'@example.test']);

        if ($keys !== []) {
            $role = Role::create(['name' => 'role '.uniqid(), 'guard_name' => $guard]);

            foreach ($keys as $key) {
                $role->givePermissionTo(Permission::findOrCreate($key, $guard));
            }

            $user->assignRole($role);
        }

        return $user;
    }
}

<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Data\Permission;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Enums\PolicyState;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Support\Text;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\CallbackPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesEveryOrderKey;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\DigitDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\DigitKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission as StoredPermission;

it('returns one entry per key, with everything a seeder or a check needs', function (): void {
    Gate::policy(Order::class, NamesEveryOrderKey::class);

    expect(FinProtector::find('order.update'))->toEqual(new Permission(
        key: 'order.update',
        ability: 'update',
        label: 'Edit',
        entityLabel: 'Orders',
        group: null,
        description: null,
        model: Order::class,
        panels: ['staff'],
        sources: [OrderResource::class],
        policyState: PolicyState::Policy,
    ))
        ->and(FinProtector::find('nothing.here'))->toBeNull()
        ->and(FinProtector::keys())->toBe(array_keys(FinProtector::permissions()))
        ->and(FinProtector::keys())->toHaveCount(42)
        ->and(array_unique(FinProtector::keys()))->toHaveCount(42);
});

it('returns every key as a string, whatever a plugin, the config, a class, a builder or a discovery class hands over', function (?string $discovery, ?string $builder, int $refused): void {
    Filament::getPanel('staff')->plugins([new CallbackPlugin('digits', fn (): array => ['2024' => [], '007' => [], 'real.key' => []])]);
    config()->set('fin-protector.custom', ['1999' => [], '-5' => []]);
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => '123'], 'add' => ['456']]]);
    config()->set('fin-protector.resolvers', ['discovery' => $discovery, 'keys' => $builder]);

    $keys = FinProtector::keys();
    $refusals = array_filter(FinProtector::findings(), fn (Finding $finding): bool => $finding->type === FindingType::UnsafeKey && $finding->details['reason'] === 'digits');

    expect($keys)->each->toBeString()
        ->and(array_filter($keys, Text::isNumber(...)))->toBe([])
        ->and(array_keys(FinProtector::permissions()))->toBe($keys)
        ->and(array_map(fn (Permission $permission): string => $permission->key, array_values(FinProtector::permissions())))->toBe($keys)
        ->and($keys)->toContain('real.key', 'acme.purge')
        ->and($refusals)->toHaveCount($refused);
})->with([
    'the package\'s own classes' => [null, null, 1],
    'a discovery class that hands over digits' => [DigitDiscovery::class, null, 2],
    'a builder that answers with digits' => [null, DigitKeys::class, 12],
]);

it('returns one entry per class per panel', function (): void {
    $rows = array_map(fn ($entry): string => $entry->entity->panel.' '.class_basename($entry->entity->class), FinProtector::entities());

    expect($rows)->toBe([
        'admin PostResource', 'admin RoleResource', 'admin MediaResource', 'admin ThingResource', 'admin GeneralSettings', 'admin Reports', 'admin RevenueChart', 'admin PostStats',
        'staff PostResource', 'staff PostReviewResource', 'staff OrderResource', 'staff PostStats',
    ]);
});

it('keeps the two lists apart: mistakes in declarations, and keys claimed twice', function (): void {
    config()->set('fin-protector.custom', ['order.view' => []]);

    expect(FinProtector::findings())->toHaveCount(2)
        ->and(FinProtector::collisions())->toHaveCount(1);
});

it('is the same object through the facade, the container and injection, for one request', function (): void {
    $registry = app(PermissionRegistry::class);

    expect(FinProtector::getFacadeRoot())->toBe($registry)
        ->and(app(PermissionRegistry::class))->toBe($registry)
        ->and(app()->isShared(PermissionRegistry::class))->toBeTrue();

    FinProtector::keys();
    app()->forgetScopedInstances();

    expect(app(PermissionRegistry::class))->not->toBe($registry)
        ->and(FinProtector::getFacadeRoot())->not->toBe($registry)
        ->and(FinProtector::getFacadeRoot())->toBe(app(PermissionRegistry::class));
});

it('builds once per language and then answers from what it built', function (): void {
    $first = FinProtector::entities()[0];

    expect(FinProtector::entities()[0])->toBe($first)
        ->and(FinProtector::find('order.view'))->toBe(FinProtector::find('order.view'));

    app()->setLocale('fr');

    expect(FinProtector::entities()[0])->not->toBe($first);

    app()->setLocale('en');

    expect(FinProtector::entities()[0])->toBe($first);

    FinProtector::forget();

    expect(FinProtector::entities()[0])->not->toBe($first)
        ->and(FinProtector::entities()[0])->toEqual($first);
});

it('is not resolved when the app boots or when a panel page is served', function (): void {
    expect(app()->resolved(PermissionRegistry::class))->toBeFalse();

    $user = User::create(['name' => 'Probe', 'email' => 'probe@example.com']);

    $this->actingAs($user)->get('/admin')->assertOk();
    $this->actingAs($user)->get('/admin/things/archive')->assertOk();
    $this->usesPanel('admin', $user);
    Livewire::test(Dashboard::class)->assertOk();

    expect(app()->resolved(PermissionRegistry::class))->toBeFalse();

    FinProtector::keys();

    expect(app()->resolved(PermissionRegistry::class))->toBeTrue();
});

it('runs no query and writes nothing', function (): void {
    DB::enableQueryLog();

    FinProtector::keys();
    FinProtector::entities();
    FinProtector::findings();
    FinProtector::collisions();

    expect(DB::getQueryLog())->toBe([]);
});

it('feeds a seeder', function (): void {
    foreach (FinProtector::keys() as $key) {
        StoredPermission::findOrCreate($key, 'web');
    }

    expect(StoredPermission::count())->toBe(42)
        ->and(StoredPermission::where('name', 'post.publish')->exists())->toBeTrue();
});

it('leaves the panel of the request and its configuration keys as they were', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setCurrentResourceConfigurationKey('archive');
    Filament::setCurrentPageConfigurationKey('monthly');

    FinProtector::entities();

    expect(Filament::getCurrentPanel()->getId())->toBe('admin')
        ->and(Filament::getCurrentResourceConfigurationKey())->toBe('archive')
        ->and(Filament::getCurrentPageConfigurationKey())->toBe('monthly');
});

it('is one final class, bound for the length of a request', function (): void {
    expect((new ReflectionClass(PermissionRegistry::class))->isFinal())->toBeTrue()
        ->and(array_map(fn (ReflectionMethod $method): string => $method->getName(), (new ReflectionClass(PermissionRegistry::class))->getMethods(ReflectionMethod::IS_PUBLIC)))
        ->toBe(['__construct', 'keys', 'permissions', 'find', 'entities', 'findings', 'collisions', 'forget', 'standardAbilityLabels']);
});

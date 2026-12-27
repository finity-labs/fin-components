<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Data\Permission;
use FinityLabs\FinProtector\Data\PolicyReport;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Enums\PolicyState;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\PanelContext;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Registry\PolicyInspector;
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

it('asks no policy where it is made not to', function (): void {
    Gate::policy(Order::class, NamesEveryOrderKey::class);
    config()->set('fin-protector.custom', ['order.view' => []]);

    $scoped = app(PermissionRegistry::class);
    $quiet = new PermissionRegistry(app(), app(PanelContext::class), app(PolicyInspector::class), inspectsPolicies: false);

    // An entry and a permission with what a policy would add left out.
    $entry = fn (EntityEntry $entry): array => [$entry->entity, $entry->label, $entry->group, $entry->description, $entry->keys, $entry->abilityLabels, $entry->collisions, $entry->abilityNameCollisions, $entry->refused];
    $permission = fn (Permission $permission): array => [...get_object_vars($permission), 'policyState' => null];

    expect($quiet->entities())->toHaveCount(12)
        ->and(array_filter(array_map(fn (EntityEntry $entry): ?PolicyReport => $entry->policy, $quiet->entities())))->toBe([])
        ->and(array_filter(array_map(fn (Permission $permission): ?PolicyState => $permission->policyState, $quiet->permissions())))->toBe([])
        // Keys, labels, groups, collisions and findings are what the scoped registry gives.
        ->and($quiet->keys())->toBe($scoped->keys())
        ->and(array_map($entry, $quiet->entities()))->toEqual(array_map($entry, $scoped->entities()))
        ->and(array_map($permission, $quiet->permissions()))->toEqual(array_map($permission, $scoped->permissions()))
        ->and($quiet->collisions())->toEqual($scoped->collisions())
        ->and($quiet->collisions())->toHaveCount(1)
        ->and($quiet->findings())->toEqual($scoped->findings())
        ->and($quiet->findings())->toHaveCount(2)
        ->and($quiet->standardAbilityLabels())->toBe($scoped->standardAbilityLabels())
        // The scoped registry's entries keep their reports: every resource has one, and the order's names its policy.
        ->and(finProtectorEntry(OrderResource::class, 'staff')->policy?->policy)->toBe(NamesEveryOrderKey::class)
        ->and(FinProtector::find('order.update')->policyState)->toBe(PolicyState::Policy)
        ->and($quiet->find('order.update')->policyState)->toBeNull()
        ->and(array_filter($scoped->entities(), fn (EntityEntry $entry): bool => $entry->entity->type === EntityType::Resource && $entry->policy === null))->toBe([]);
});

it('hands a registry that asks no policy to whoever asks for one, and keeps the scoped one for everybody else', function (): void {
    Gate::policy(Order::class, NamesEveryOrderKey::class);

    $scoped = app(PermissionRegistry::class);
    $first = app()->make(PermissionRegistry::class, ['inspectsPolicies' => false]);
    $second = app()->make(PermissionRegistry::class, ['inspectsPolicies' => false]);

    expect($first)->toBeInstanceOf(PermissionRegistry::class)
        ->and($first)->not->toBe($scoped)
        // Another one each time: the container keeps none of them.
        ->and($second)->not->toBe($first)
        ->and($second)->not->toBe($scoped)
        // Both ask no policy.
        ->and($first->find('order.update')->policyState)->toBeNull()
        ->and($second->find('order.update')->policyState)->toBeNull()
        ->and(array_filter(array_map(fn (EntityEntry $entry): ?PolicyReport => $entry->policy, $first->entities())))->toBe([])
        // The scoped one is still the one everybody else gets, and it asks its policies.
        ->and(app(PermissionRegistry::class))->toBe($scoped)
        ->and(FinProtector::getFacadeRoot())->toBe($scoped)
        ->and(app()->isShared(PermissionRegistry::class))->toBeTrue()
        ->and(app(PermissionRegistry::class)->find('order.update')->policyState)->toBe(PolicyState::Policy)
        // The default is to ask: a registry made with no word about it is the registry as it was.
        ->and((new ReflectionClass(PermissionRegistry::class))->getConstructor()->getParameters()[3]->getName())->toBe('inspectsPolicies')
        ->and((new ReflectionClass(PermissionRegistry::class))->getConstructor()->getParameters()[3]->getDefaultValue())->toBeTrue();
});

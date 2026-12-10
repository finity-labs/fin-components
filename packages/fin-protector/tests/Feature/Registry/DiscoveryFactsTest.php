<?php

declare(strict_types=1);

use Acme\Audit\Pages\Timeline;
use Acme\Audit\Resources\Entries\EntryResource;
use Acme\Audit\Resources\Entries\UserResource;
use Acme\Audit\Widgets\EntryCount;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Registry\PanelContext;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\CallbackPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;

it('says which package a class lives in, by the class and not by its model', function (): void {
    Filament::getPanel('staff')->resources([EntryResource::class, UserResource::class])->pages([Timeline::class]);
    config()->set('fin-protector.overrides', [Timeline::class => []]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, EntryResource::class, 'staff')->package)->toBe('audit')
        ->and(finProtectorEntity($result, UserResource::class, 'staff')->package)->toBe('audit')
        ->and(finProtectorEntity($result, Timeline::class, 'staff')->package)->toBe('audit')
        ->and(finProtectorEntity($result, EntryCount::class, 'staff')->package)->toBe('audit')
        ->and(finProtectorEntity($result, OrderResource::class, 'staff')->package)->toBeNull()
        ->and(finProtectorEntity($result, MediaResource::class, 'admin')->package)->toBeNull();
});

it('keeps the resources that show a widget, and whether the panel\'s own list has it', function (): void {
    $result = finProtectorDiscover();
    $onResource = finProtectorEntity($result, PostStats::class, 'admin');
    $onPanel = finProtectorEntity($result, RevenueChart::class, 'admin');

    expect($onResource->resources)->toBe([PostResource::class])
        ->and($onResource->registeredPlainly)->toBeFalse()
        ->and($onPanel->resources)->toBe([])
        ->and($onPanel->registeredPlainly)->toBeTrue();

    Filament::getPanel('admin')->widgets([PostStats::class]);

    $onBoth = finProtectorEntity(finProtectorDiscover(), PostStats::class, 'admin');

    expect($onBoth->resources)->toBe([PostResource::class])
        ->and($onBoth->registeredPlainly)->toBeTrue();
});

it('keeps every plugin that declared a key, and none for a key from the config alone', function (): void {
    Filament::getPanel('staff')->plugins([new CallbackPlugin('second', fn (): array => ['acme.purge' => [], 'second.key' => []])]);
    config()->set('fin-protector.custom', ['acme.purge' => ['label' => 'Empty the library'], 'host.key' => []]);

    $custom = finProtectorDiscover()->customPermissions;

    expect($custom['acme.purge']->plugins)->toBe(['acme', 'second'])
        ->and($custom['acme.purge']->plugin)->toBe('acme')
        ->and($custom['acme.purge']->label)->toBe('Empty the library')
        ->and($custom['second.key']->plugins)->toBe(['second'])
        ->and($custom['host.key']->plugins)->toBe([])
        ->and($custom['host.key']->plugin)->toBeNull();
});

it('returns a changed copy and leaves the original as it was', function (): void {
    $result = finProtectorDiscover();
    $entity = finProtectorEntity($result, OrderResource::class, 'staff');
    $copy = $entity->with(abilities: ['viewAny'], keys: ['viewAny' => 'ViewAny:Order']);

    expect($copy)->not->toBe($entity)
        ->and($copy->abilities)->toBe(['viewAny'])
        ->and($copy->keys)->toBe(['viewAny' => 'ViewAny:Order'])
        ->and($copy->class)->toBe($entity->class)
        ->and($copy->model)->toBe($entity->model)
        ->and($entity->keys)->toBe([])
        ->and($result->with(entities: [$copy])->entities)->toBe([$copy])
        ->and($result->with(entities: [$copy])->customPermissions)->toBe($result->customPermissions)
        ->and(fn () => $entity->with(abilites: []))->toThrow(Error::class, 'Unknown named parameter $abilites');
});

it('returns a changed copy of a custom permission', function (): void {
    $permission = new CustomPermission(key: 'acme.purge', label: 'Purge', panels: ['admin'], plugin: 'acme', plugins: ['acme']);
    $copy = $permission->with(label: 'Empty the library', group: 'Media');

    expect($copy)->toEqual(new CustomPermission(key: 'acme.purge', label: 'Empty the library', group: 'Media', panels: ['admin'], plugin: 'acme', plugins: ['acme']))
        ->and($permission->label)->toBe('Purge');
});

it('asks inside a panel and puts back what was current, also after a throw', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setCurrentResourceConfigurationKey('archive');
    Filament::setCurrentPageConfigurationKey('monthly');

    $context = new PanelContext;

    $seen = $context->within(Filament::getPanel('staff'), fn (): array => [
        Filament::getCurrentPanel()->getId(),
        Filament::getCurrentResourceConfigurationKey(),
        Filament::getCurrentPageConfigurationKey(),
    ]);

    expect($seen)->toBe(['staff', null, null])
        ->and(fn () => $context->within(Filament::getPanel('staff'), fn () => throw new RuntimeException('asked and failed')))->toThrow(RuntimeException::class, 'asked and failed')
        ->and(Filament::getCurrentPanel()->getId())->toBe('admin')
        ->and(Filament::getCurrentResourceConfigurationKey())->toBe('archive')
        ->and(Filament::getCurrentPageConfigurationKey())->toBe('monthly');
});

it('is the package\'s discovery behind a contract a host\'s class can wrap', function (): void {
    expect(app(PanelDiscovery::class))->toBeInstanceOf(DiscoversPermissions::class)
        ->and((new ReflectionClass(PanelDiscovery::class))->isFinal())->toBeTrue()
        ->and((string) (new ReflectionMethod(DiscoversPermissions::class, 'discover'))->getReturnType())->toBe('FinityLabs\\FinProtector\\Data\\DiscoveryResult');
});

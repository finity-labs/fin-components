<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\DeclarationReader;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Pages\AuditLog;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\BadKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\KeysByMethod;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\PinnedRoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;

it('reads keys from the attribute and carries them as written', function (): void {
    Filament::getPanel('staff')->resources([PinnedRoleResource::class]);

    $result = finProtectorDiscover();
    $entity = finProtectorEntity($result, PinnedRoleResource::class, 'staff');

    expect($entity->key)->toBe('role')
        ->and($entity->keys)->toBe(['deleteAny' => 'roles:purge'])
        ->and($entity->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']);
});

it('records a key for an ability the class does not end up with', function (): void {
    Filament::getPanel('staff')->resources([PinnedRoleResource::class]);

    expect(finProtectorFindings(finProtectorDiscover(), PinnedRoleResource::class))->toBe([
        [FindingType::UnknownAbility, ['layer' => 'class', 'field' => 'keys', 'ability' => 'export'], 'staff'],
    ]);
});

it('reads keys from the static method', function (): void {
    Filament::getPanel('staff')->pages([KeysByMethod::class]);

    $entity = finProtectorEntity(finProtectorDiscover(), KeysByMethod::class, 'staff');

    expect($entity->keys)->toBe(['view' => 'reports.sales'])
        ->and($entity->declaredOnClass)->toBeTrue();
});

it('reads keys from an overrides entry, which is also how a page that asks for nothing is listed', function (): void {
    config()->set('fin-protector.overrides', [AuditLog::class => ['keys' => ['view' => 'view-audit-log']]]);

    $result = finProtectorDiscover();
    $entity = finProtectorEntity($result, AuditLog::class, 'admin');

    expect($entity->keys)->toBe(['view' => 'view-audit-log'])
        ->and($entity->namedInConfig)->toBeTrue()
        ->and(finProtectorFindings($result, AuditLog::class))->toBe([]);
});

it('lets the later layer win per ability, and counts a key for an ability the config adds', function (): void {
    Filament::getPanel('staff')->resources([PinnedRoleResource::class]);
    config()->set('fin-protector.overrides', [
        PinnedRoleResource::class => ['add' => ['export'], 'keys' => ['deleteAny' => 'roles.wipe', 'view' => 'roles.show']],
    ]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, PinnedRoleResource::class, 'staff')->keys)->toBe(['deleteAny' => 'roles.wipe', 'export' => 'never-offered', 'view' => 'roles.show'])
        ->and(finProtectorFindings($result, PinnedRoleResource::class))->toBe([]);
});

it('drops the key of an ability a later layer removes, and records it', function (): void {
    Filament::getPanel('staff')->resources([PinnedRoleResource::class]);
    config()->set('fin-protector.overrides', [PinnedRoleResource::class => ['except' => ['deleteAny']]]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, PinnedRoleResource::class, 'staff')->keys)->toBe([])
        ->and(array_column(finProtectorFindings($result, PinnedRoleResource::class), 1))->toBe([
            ['layer' => 'class', 'field' => 'keys', 'ability' => 'deleteAny'],
            ['layer' => 'class', 'field' => 'keys', 'ability' => 'export'],
        ]);
});

it('records an entry under keys that is not ability => key, and keeps the good one', function (): void {
    Filament::getPanel('staff')->pages([BadKeys::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, BadKeys::class, 'staff')->keys)->toBe(['export' => 'audit.export'])
        ->and(finProtectorFindings($result, BadKeys::class))->toBe([
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'keys', 'expected' => 'ability => key'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'keys', 'expected' => 'ability => key'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'keys', 'expected' => 'ability => key'], 'staff'],
        ]);
});

it('records keys that is not an array, from the config', function (): void {
    config()->set('fin-protector.overrides', [OrderResource::class => ['keys' => 'order.view']]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, OrderResource::class, 'staff')->keys)->toBe([])
        ->and(finProtectorFindings($result, OrderResource::class))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'keys', 'expected' => 'array'], 'staff'],
        ]);
});

it('names the config as the layer of a key it gives for an ability the class does not end up with', function (): void {
    config()->set('fin-protector.overrides', [OrderResource::class => ['keys' => ['export' => 'orders.export']]]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, OrderResource::class, 'staff')->keys)->toBe([])
        ->and(finProtectorFindings($result, OrderResource::class))->toBe([
            [FindingType::UnknownAbility, ['layer' => 'config', 'field' => 'keys', 'ability' => 'export'], 'staff'],
        ]);
});

it('records a key under an empty ability name, and leaves it out', function (): void {
    config()->set('fin-protector.overrides', [OrderResource::class => ['keys' => ['' => 'orders.nameless', 'view' => 'orders.show']]]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, OrderResource::class, 'staff')->keys)->toBe(['view' => 'orders.show'])
        ->and(finProtectorFindings($result, OrderResource::class))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'keys', 'expected' => 'ability => key'], 'staff'],
        ]);
});

it('carries a key with spaces around it as written', function (): void {
    config()->set('fin-protector.overrides', [OrderResource::class => ['keys' => ['view' => ' orders.show ']]]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, OrderResource::class, 'staff')->keys)->toBe(['view' => ' orders.show '])
        ->and(finProtectorFindings($result, OrderResource::class))->toBe([]);
});

it('builds the keys of a class whose pinned key is blank as if none was pinned, and never from the ability\'s name alone', function (string $blank): void {
    config()->set('fin-protector.overrides', [OrderResource::class => ['key' => $blank]]);

    $pinned = finProtectorEntry(OrderResource::class, 'staff');

    config()->set('fin-protector.overrides', []);
    FinProtector::forget();

    expect($pinned->keys)->toBe(finProtectorEntry(OrderResource::class, 'staff')->keys)
        ->and($pinned->keys['viewAny'])->not->toBe('viewAny')
        ->and($pinned->keys['viewAny'])->not->toStartWith(' ');
})->with(['', '   ']);

it('gives an entity with no keys an empty map', function (): void {
    expect(finProtectorEntity(finProtectorDiscover(), OrderResource::class, 'staff')->keys)->toBe([]);
});

it('reads keys the same way from the attribute and from the method', function (): void {
    $reader = new DeclarationReader;

    [$byAttribute] = $reader->fromClass(PinnedRoleResource::class);
    [$byMethod] = $reader->fromClass(KeysByMethod::class);
    [$fromConfig] = $reader->fromOverride(OrderResource::class, ['keys' => ['view' => 'orders.show']]);

    expect($byAttribute->keys)->toBe(['deleteAny' => 'roles:purge', 'export' => 'never-offered'])
        ->and($byMethod->keys)->toBe(['view' => 'reports.sales'])
        ->and($fromConfig->keys)->toBe(['view' => 'orders.show'])
        ->and($reader->fromClass(OrderResource::class)[0]->keys)->toBeNull();
});

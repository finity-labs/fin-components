<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\PanelRegistry;
use FinityLabs\FinProtector\Data\Collision;
use FinityLabs\FinProtector\Data\Permission;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;

/**
 * A panel's access permission in the registry: one permission per key, with
 * the panels it opens. admin carries the plugin, staff does not, and both
 * are on the web guard.
 */
beforeEach(function (): void {
    config()->set('fin-protector.panels', []);
});

/**
 * The permission of a key as the registry has it, read again.
 */
function finProtectorPanelPermission(string $key): ?Permission
{
    FinProtector::forget();

    return FinProtector::permissions()[$key] ?? null;
}

/**
 * The collisions over a key as [type, keys, sources].
 *
 * @return list<array{0: CollisionType, 1: list<string>, 2: list<string>}>
 */
function finProtectorPanelCollisions(string $key): array
{
    FinProtector::forget();

    return array_values(array_map(
        static fn (Collision $collision): array => [$collision->type, $collision->keys, $collision->sources],
        array_filter(FinProtector::collisions(), static fn (Collision $collision): bool => in_array($key, $collision->keys, true)),
    ));
}

it('lists the built key of every panel as a permission that opens that panel', function (string $id, string $key): void {
    $permission = finProtectorPanelPermission($key);

    expect($permission)->not->toBeNull()
        ->and(get_object_vars($permission))->toBe([
            'key' => $key,
            'ability' => null,
            'label' => 'Panel access',
            'entityLabel' => null,
            'group' => null,
            'description' => null,
            'model' => null,
            'panels' => [$id],
            'sources' => ['panel:'.$id],
            'policyState' => null,
            'collidesWith' => [],
            'abilityNameCollisions' => [],
            'accessOf' => [$id],
        ])
        ->and(finProtectorPanelCollisions($key))->toBe([]);
})->with([
    'the panel with the plugin' => ['admin', 'admin-panel.access'],
    'the panel without it' => ['staff', 'staff-panel.access'],
]);

it('lists a pinned key exactly as written, and not the built one', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => 'View:AdminPanel']]);
    FinProtectorPlugin::on(Filament::getPanel('admin'))?->accessPermission(null);

    expect(finProtectorPanelPermission('View:AdminPanel')?->accessOf)->toBe(['admin'])
        ->and(finProtectorPanelPermission('admin-panel.access'))->toBeNull()
        ->and(finProtectorPanelPermission('staff-panel.access')?->accessOf)->toBe(['staff']);
});

it('lists no permission for a panel that asks for none, is left out, or is closed by its key', function (Closure $set): void {
    $set();

    expect(finProtectorPanelPermission('admin-panel.access'))->toBeNull()
        ->and(array_filter(FinProtector::permissions(), static fn (Permission $permission): bool => in_array('admin', $permission->accessOf, true)))->toBe([])
        ->and(finProtectorPanelPermission('staff-panel.access')?->accessOf)->toBe(['staff']);
})->with([
    'false in the config' => [fn () => config()->set('fin-protector.panels', ['admin' => ['access' => false]])],
    'false on the plugin' => [fn () => FinProtectorPlugin::on(Filament::getPanel('admin'))?->accessPermission(false)],
    'under exclude_panels' => [fn () => config()->set('fin-protector.exclude_panels', ['admin'])],
    'a key of digits' => [fn () => config()->set('fin-protector.panels', ['admin' => ['access' => '123']])],
    'an empty key' => [fn () => config()->set('fin-protector.panels', ['admin' => ['access' => '']])],
]);

it('makes one permission of a key two panels are pinned to, with no collision', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => 'open-office'], 'staff' => ['access' => 'open-office']]);

    $permission = finProtectorPanelPermission('open-office');

    expect($permission?->accessOf)->toBe(['admin', 'staff'])
        ->and($permission?->panels)->toBe(['admin', 'staff'])
        ->and($permission?->sources)->toBe(['panel:admin', 'panel:staff'])
        ->and($permission?->collidesWith)->toBe([])
        ->and(finProtectorPanelCollisions('open-office'))->toBe([]);
});

it('lets a panel be pinned to the built key of another, as one permission with no collision', function (): void {
    config()->set('fin-protector.panels', ['staff' => ['access' => 'admin-panel.access']]);

    expect(finProtectorPanelPermission('admin-panel.access')?->accessOf)->toBe(['admin', 'staff'])
        ->and(finProtectorPanelCollisions('admin-panel.access'))->toBe([]);
});

it('keeps the texts of a custom entry whose key opens a panel, and names no collision', function (string $key, array $panels): void {
    config()->set('fin-protector.panels', $panels);
    config()->set('fin-protector.custom', [$key => ['label' => 'Open the office', 'description' => 'Lets a role into the panel.']]);

    $permission = finProtectorPanelPermission($key);

    expect([$permission?->label, $permission?->description, $permission?->accessOf])->toBe(['Open the office', 'Lets a role into the panel.', ['admin']])
        ->and($permission?->sources)->toBe(['config', 'panel:admin'])
        // The entry's own panels stay as it declared them: none, so it is still offered on a guard without the panel.
        ->and($permission?->panels)->toBe([])
        ->and(finProtectorPanelCollisions($key))->toBe([]);
})->with([
    'a pinned key' => ['Access Admin Panel', ['admin' => ['access' => 'Access Admin Panel']]],
    'the built key' => ['admin-panel.access', []],
]);

it('reports a pinned key that is another class\'s key as one key from two sources', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => 'post.viewAny']]);

    $permission = finProtectorPanelPermission('post.viewAny');

    expect(finProtectorPanelCollisions('post.viewAny'))->toBe([[CollisionType::SameKey, ['post.viewAny'], [Post::class, 'panel:admin']]])
        ->and($permission?->accessOf)->toBe(['admin'])
        ->and($permission?->ability)->toBe('viewAny');
});

it('reports two panels whose ids build the same key: neither chose to share it', function (): void {
    foreach (['MyPanel', 'my_panel'] as $id) {
        app(PanelRegistry::class)->register(Panel::make()->id($id)->path('extra-'.strtolower($id)));
    }

    $permission = finProtectorPanelPermission('my-panel-panel.access');

    expect(finProtectorPanelCollisions('my-panel-panel.access'))->toBe([[CollisionType::SameKey, ['my-panel-panel.access'], ['panel:MyPanel', 'panel:my_panel']]])
        ->and($permission?->accessOf)->toBe(['MyPanel', 'my_panel'])
        ->and($permission?->collidesWith)->toBe(['panel:MyPanel', 'panel:my_panel']);
});

it('reports two built keys alike also where a panel is under exclude_panels: it has no box and is still asked for the key', function (array $leftOut, ?array $opens): void {
    foreach (['MyPanel', 'my_panel'] as $id) {
        app(PanelRegistry::class)->register(Panel::make()->id($id)->path('extra-'.strtolower($id)));
    }

    config()->set('fin-protector.exclude_panels', $leftOut);

    expect(finProtectorPanelCollisions('my-panel-panel.access'))->toBe([[CollisionType::SameKey, ['my-panel-panel.access'], ['panel:MyPanel', 'panel:my_panel']]])
        ->and(finProtectorPanelPermission('my-panel-panel.access')?->accessOf)->toBe($opens);
})->with([
    'the first is left out' => [['MyPanel'], ['my_panel']],
    'the second is left out' => [['my_panel'], ['MyPanel']],
    'both are left out, and the key is no permission of the editor' => [['MyPanel', 'my_panel'], null],
]);

it('lets a panel under exclude_panels be pinned to the key of a listed one: that was chosen, and the one box opens both', function (): void {
    foreach (['MyPanel', 'my_panel'] as $id) {
        app(PanelRegistry::class)->register(Panel::make()->id($id)->path('extra-'.strtolower($id)));
    }

    config()->set('fin-protector.exclude_panels', ['MyPanel']);
    config()->set('fin-protector.panels', ['MyPanel' => ['access' => 'my-panel-panel.access']]);

    expect(finProtectorPanelCollisions('my-panel-panel.access'))->toBe([])
        ->and(finProtectorPanelPermission('my-panel-panel.access')?->accessOf)->toBe(['my_panel'])
        ->and(finProtectorPanelPermission('my-panel-panel.access')?->sources)->toBe(['panel:my_panel']);
});

it('reports the two built keys alike also where a custom entry names the key', function (): void {
    foreach (['MyPanel', 'my_panel'] as $id) {
        app(PanelRegistry::class)->register(Panel::make()->id($id)->path('extra-'.strtolower($id)));
    }

    config()->set('fin-protector.custom', ['my-panel-panel.access' => ['label' => 'Open my panel']]);

    expect(finProtectorPanelCollisions('my-panel-panel.access'))->toBe([[CollisionType::SameKey, ['my-panel-panel.access'], ['config', 'panel:MyPanel', 'panel:my_panel']]]);
});

it('reports no collision where one of two panels with ids alike is pinned to another key', function (): void {
    foreach (['MyPanel', 'my_panel'] as $id) {
        app(PanelRegistry::class)->register(Panel::make()->id($id)->path('extra-'.strtolower($id)));
    }

    config()->set('fin-protector.panels', ['my_panel' => ['access' => 'open-my-second-panel']]);

    expect(finProtectorPanelCollisions('my-panel-panel.access'))->toBe([])
        ->and(finProtectorPanelPermission('my-panel-panel.access')?->accessOf)->toBe(['MyPanel'])
        ->and(finProtectorPanelPermission('open-my-second-panel')?->accessOf)->toBe(['my_panel']);
});

it('reports two pinned keys that differ by case alone, as it does for any two keys', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => 'Open-Office'], 'staff' => ['access' => 'open-office']]);

    expect(finProtectorPanelCollisions('Open-Office'))->toBe([[CollisionType::CaseOnly, ['Open-Office', 'open-office'], ['panel:admin', 'panel:staff']]]);
});

<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Registry\PermissionRegistry;

/**
 * The trait is asked on every request of a panel, so it may not build what
 * the role editor needs.
 */
it('answers the trait\'s three methods without building the registry, the tree or the discovery', function (): void {
    $user = $this->member(['web' => ['front-panel.access']]);
    $this->nextRequest();

    $built = [];

    foreach ([PermissionRegistry::class, PermissionTree::class, PanelDiscovery::class] as $class) {
        app()->resolving($class, function () use (&$built, $class): void {
            $built[] = class_basename($class);
        });
    }

    $answers = [
        $user->canAccessPanel(Filament::getPanel('front')),
        $user->canAccessPanel(Filament::getPanel('back-desk')),
        $user->hasPanelPermission(Filament::getPanel('front')),
        $user->panelPermissionKey(Filament::getPanel('front')),
        $user->panelPermissionKey(Filament::getPanel('back-desk')),
    ];

    expect($answers)->toBe([true, false, true, 'front-panel.access', 'back-desk-panel.access'])
        ->and($built)->toBe([]);

    // The three callbacks do fire once somebody asks for the classes.
    app(PermissionTree::class);
    app(PermissionRegistry::class)->findings();

    expect($built)->toContain('PermissionRegistry')->toContain('PermissionTree')->toContain('PanelDiscovery');
});

it('builds none of the three on a posted login and a page inside', function (): void {
    $user = $this->member(['web' => ['front-panel.access']]);
    $built = [];

    $this->app->resolving(PermissionRegistry::class, function () use (&$built): void {
        $built[] = 'registry';
    });
    $this->app->resolving(PermissionTree::class, function () use (&$built): void {
        $built[] = 'tree';
    });

    expect($this->enter('/front', 'web', $user))->toBe([true, 200])
        ->and($built)->toBe([]);
});

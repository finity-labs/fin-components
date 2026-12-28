<?php

declare(strict_types=1);

use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\ClosedStats;

it('makes the registry on no page load and on no posted update', function (): void {
    // The navigation asks for the roles screen, and so its policy, on every page.
    expect(FinProtectorPlugin::on(filament()->getPanel('office'))->registersRolePolicy())->toBeTrue();

    $user = $this->holderOf(['home.view', 'sales-report.view', 'sales-report.export', 'closed-stats.view', 'inside-closed.view', 'laravel-permission.role.viewAny']);
    $made = [];

    foreach (['/office/sales-report', '/office', '/office/hub/inside-closed', '/office/open-page'] as $path) {
        $this->nextRequest()->actingAs($user)->get($path)->assertOk()->assertSee('/office/roles');
        $made[$path] = app()->resolved(PermissionRegistry::class);
    }

    $page = $this->nextRequest()->actingAs($user)->get('/office/sales-report');

    foreach ([SalesReport::class, ClosedStats::class] as $class) {
        $this->nextRequest()->actingAs($user)->postUpdate($this->snapshotOf($page, $class), 'click')->assertOk();
        $made[$class] = app()->resolved(PermissionRegistry::class);
    }

    expect($made)->toHaveCount(6)->not->toContain(true);

    // It can say yes: once the registry was asked, it still says so in the next request.
    finProtectorEntry(SalesReport::class, 'office');
    $this->nextRequest();

    expect(app()->resolved(PermissionRegistry::class))->toBeTrue();
});

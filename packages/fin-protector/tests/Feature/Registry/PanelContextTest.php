<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Panel;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ContextAwarePage;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ThrowingPages;

/**
 * A request to /admin/things/archive leaves admin as the current panel and
 * "archive" as the current resource configuration key. Discovery may run in
 * the middle of such a request, so every test here starts from that state.
 *
 * The second test leaves a resource whose getPages() throws on the panel.
 * Discovery catches that itself and records it, so the walk still ends the
 * ordinary way.
 */
beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setCurrentResourceConfigurationKey('archive');
    Filament::setCurrentPageConfigurationKey('monthly');
});

it('reads each class with its own panel current and no configuration key', function (): void {
    Filament::getPanel('staff')->pages([ContextAwarePage::class]);

    $page = finProtectorEntity(finProtectorDiscover(), ContextAwarePage::class, 'staff');

    expect($page->group)->toBe('staff')
        ->and($page->description)->toBe('resource key: NULL, page key: NULL');
});

it('puts back the panel and both configuration keys', function (): void {
    Filament::getPanel('staff')->resources([ThrowingPages::class]);

    finProtectorDiscover();

    expect(Filament::getCurrentPanel()->getId())->toBe('admin')
        ->and(Filament::getCurrentResourceConfigurationKey())->toBe('archive')
        ->and(Filament::getCurrentPageConfigurationKey())->toBe('monthly');
});

it('leaves no panel current when none was', function (): void {
    Filament::setCurrentPanel(null);
    Filament::setCurrentResourceConfigurationKey(null);
    Filament::setCurrentPageConfigurationKey(null);

    finProtectorDiscover();

    expect(Filament::getCurrentPanel())->toBeNull()
        ->and(Filament::getCurrentResourceConfigurationKey())->toBeNull()
        ->and(Filament::getCurrentPageConfigurationKey())->toBeNull();
});

it('never boots a panel, so the panel of the request still can', function (): void {
    $booted = [];

    foreach (Filament::getPanels() as $panel) {
        $panel->bootUsing(function (Panel $panel) use (&$booted): void {
            $booted[] = $panel->getId();
        });
    }

    finProtectorDiscover();

    expect($booted)->toBe([]);

    Filament::bootCurrentPanel();

    expect($booted)->toBe(['admin']);
});

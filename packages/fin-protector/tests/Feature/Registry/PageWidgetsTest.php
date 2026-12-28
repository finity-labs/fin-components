<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Pages\Page;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Registry\PanelContext;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Resources\BillsResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Resources\ReceiptsResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets;

/**
 * A widget that no panel and no resource names, only a page: above its
 * content, below it, or on the list of a dashboard. It is listed like any
 * other widget that asks for a permission, and it says which pages show it.
 */
it('finds the widgets a page shows above and below its content, each once, and lists the ones that ask for a permission', function (): void {
    Filament::getPanel('staff')->pages([Pages\SalesPage::class]);

    $result = finProtectorDiscover();
    $totals = finProtectorEntity($result, Widgets\Totals::class, 'staff');

    expect($totals->type)->toBe(EntityType::Widget)
        ->and($totals->registeredPlainly)->toBeFalse()
        ->and($totals->resources)->toBe([])
        // The page names it above and below.
        ->and($totals->pages)->toBe([Pages\SalesPage::class])
        // Handed over with its settings, and in the second list.
        ->and(finProtectorEntity($result, Widgets\TopCustomers::class, 'staff')->pages)->toBe([Pages\SalesPage::class])
        ->and(finProtectorEntity($result, Widgets\TopCustomers::class, 'staff')->abilities)->toBe(['view', 'refresh'])
        // It asks for no permission, so nobody lists it, wherever it stands.
        ->and(finProtectorEntity($result, Widgets\Clock::class, 'staff'))->toBeNull()
        ->and(finProtectorEntity($result, Widgets\Totals::class, 'admin'))->toBeNull()
        ->and(finProtectorEntity($result, Pages\SalesPage::class, 'staff')->pages)->toBe([]);
});

it('finds the widgets of a dashboard\'s own list, and takes the panel\'s list for the dashboard of no page', function (): void {
    Filament::getPanel('staff')->pages([Pages\Board::class]);

    expect(finProtectorEntity(finProtectorDiscover(), Widgets\Pinned::class, 'staff')->pages)->toBe([Pages\Board::class])
        ->and(array_keys(PanelDiscovery::widgetsOf(Pages\Board::class)))->toBe(['getWidgets'])
        // Filament's own dashboard shows what the panel lists. No method of it is asked.
        ->and(PanelDiscovery::widgetsOf(Filament\Pages\Dashboard::class))->toBe([])
        ->and(PanelDiscovery::widgetsOf(Page::class))->toBe([]);
});

it('gives a widget on two pages one entry that names both, in the order of the pages', function (): void {
    Filament::getPanel('staff')->pages([Pages\TaxPage::class, Pages\SalesPage::class]);

    $entries = array_values(array_filter(finProtectorDiscover()->entities, fn ($entity): bool => $entity->class === Widgets\Totals::class));

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->pages)->toBe([Pages\TaxPage::class, Pages\SalesPage::class]);
});

it('asks a method a parent of the app\'s wrote', function (): void {
    Filament::getPanel('staff')->pages([Pages\Heir::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, Widgets\Totals::class, 'staff')->pages)->toBe([Pages\Heir::class])
        ->and(finProtectorEntity($result, Widgets\Visits::class, 'staff')->pages)->toBe([Pages\Heir::class]);
});

it('says of a widget the panel lists too that it is on the panel\'s list, and names its pages beside that', function (): void {
    Filament::getPanel('staff')->pages([Pages\SalesPage::class])->widgets([Widgets\Totals::class]);

    $totals = finProtectorEntity(finProtectorDiscover(), Widgets\Totals::class, 'staff');

    expect($totals->registeredPlainly)->toBeTrue()
        ->and($totals->pages)->toBe([Pages\SalesPage::class]);
});

it('takes a widget on a page of a resource for the resource\'s, once where the resource names it too', function (): void {
    Filament::getPanel('staff')->resources([BillsResource::class]);

    $result = finProtectorDiscover();

    foreach ([Widgets\Unpaid::class, Widgets\Totals::class] as $widget) {
        expect(finProtectorEntity($result, $widget, 'staff')->resources)->toBe([BillsResource::class])
            ->and(finProtectorEntity($result, $widget, 'staff')->pages)->toBe([]);
    }

    // Its group is the resource's, as for a widget the resource names.
    expect(finProtectorEntry(Widgets\Totals::class, 'staff')->group)->toBe('Money');

    // On a page and another resource as well, it names all three.
    Filament::getPanel('staff')->resources([ReceiptsResource::class])->pages([Pages\TaxPage::class]);
    $totals = finProtectorEntity(finProtectorDiscover(), Widgets\Totals::class, 'staff');

    expect($totals->resources)->toBe([ReceiptsResource::class, BillsResource::class])
        ->and($totals->pages)->toBe([Pages\TaxPage::class]);
});

it('lists no widget of a resource that is left out, neither one it names nor one on its pages, and takes an exclude entry for one for no mistake', function (): void {
    Filament::getPanel('staff')->resources([BillsResource::class]);
    config()->set('fin-protector.exclude', [BillsResource::class, Widgets\Totals::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, Widgets\Unpaid::class, 'staff'))->toBeNull()
        ->and(finProtectorEntity($result, Widgets\Totals::class, 'staff'))->toBeNull()
        // On its page alone, which is left out with it.
        ->and(finProtectorFindings($result, Widgets\Totals::class))->toBe([]);
});

it('puts a widget in the group of its first page, in the menu\'s group where that page has no permission, and in a declared one before both', function (): void {
    Filament::getPanel('staff')->pages([Pages\TaxPage::class, Pages\PlainPage::class]);

    expect(finProtectorEntry(Widgets\Totals::class, 'staff')->group)->toBe('Reports')
        ->and(finProtectorEntry(Pages\PlainPage::class, 'staff'))->toBeNull()
        ->and(finProtectorEntry(Widgets\Visits::class, 'staff')->group)->toBe('Reports');

    config()->set('fin-protector.overrides', [Widgets\Visits::class => ['group' => 'Traffic']]);
    FinProtector::forget();

    expect(finProtectorEntry(Widgets\Visits::class, 'staff')->group)->toBe('Traffic');
});

it('gives it the key its trait asks for, and `generate --rows` the same', function (): void {
    Filament::getPanel('staff')->pages([Pages\SalesPage::class, Pages\PlainPage::class]);

    // The rows are planned from a registry of their own, which asks no policy.
    expect(app(RowPlanner::class)->registry()->keys())->toContain('totals.view', 'visits.view', 'top-customers.refresh');

    foreach ([Widgets\Totals::class => 'totals.view', Widgets\Visits::class => 'visits.view'] as $widget => $key) {
        expect(finProtectorEntry($widget, 'staff')->keys)->toBe(['view' => $key])
            ->and(app(PanelContext::class)->within(Filament::getPanel('staff'), $widget::permissionKey(...)))->toBe($key);
    }
});

it('costs a page whose list cannot be asked that list alone, and says so', function (): void {
    Filament::getPanel('staff')->pages([Pages\NeedsRecord::class]);

    $result = finProtectorDiscover();
    $findings = finProtectorFindings($result, Pages\NeedsRecord::class);

    expect(array_column($findings, 0))->toBe([FindingType::ClassFailed])
        ->and($findings[0][1]['method'])->toBe('getHeaderWidgets')
        ->and($findings[0][1]['message'])->toContain('$record must not be accessed before initialization')
        // The page keeps its row, and its other list is read.
        ->and(finProtectorEntity($result, Pages\NeedsRecord::class, 'staff'))->not->toBeNull()
        ->and(finProtectorEntity($result, Widgets\Totals::class, 'staff')->pages)->toBe([Pages\NeedsRecord::class]);
});

it('comes to an end where a page asks for the permissions to say what it shows', function (): void {
    Filament::getPanel('staff')->pages([Pages\AsksForTheKeys::class, Pages\SalesPage::class]);

    expect(FinProtector::keys())->toContain('sales-page.view', 'totals.view')
        ->and(finProtectorRegistryFindings(Pages\AsksForTheKeys::class))->toBe([
            [FindingType::ClassFailed, ['method' => 'getHeaderWidgets', 'message' => 'The permissions were asked for while they are being read.'], 'staff'],
        ]);

    // And once they are read, the page has its answer.
    expect((PanelDiscovery::widgetsOf(Pages\AsksForTheKeys::class)['getHeaderWidgets'])())->toBe([Widgets\Totals::class]);
});

it('lists no widget of a page that is left out, and takes an exclude entry for one for no mistake', function (): void {
    Filament::getPanel('staff')->pages([Pages\SalesPage::class]);
    config()->set('fin-protector.exclude', [Pages\SalesPage::class, Widgets\TopCustomers::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, Widgets\Totals::class, 'staff'))->toBeNull()
        ->and(finProtectorEntity($result, Widgets\TopCustomers::class, 'staff'))->toBeNull()
        ->and(finProtectorFindings($result, Widgets\TopCustomers::class))->toBe([]);

    // Another page that stays shows it still.
    Filament::getPanel('staff')->pages([Pages\TaxPage::class]);

    expect(finProtectorEntity(finProtectorDiscover(), Widgets\Totals::class, 'staff')->pages)->toBe([Pages\TaxPage::class]);
});

it('leaves out a page that does not even load, or whose list cannot be asked, without a finding', function (): void {
    Filament::getPanel('staff')->pages(['Nowhere\\Pages\\Ghost', Pages\NeedsRecord::class]);
    config()->set('fin-protector.exclude', ['Nowhere\\Pages\\Ghost', Pages\NeedsRecord::class, Widgets\Totals::class]);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, 'Nowhere\\Pages\\Ghost'))->toBe([])
        ->and(finProtectorFindings($result, Pages\NeedsRecord::class))->toBe([])
        // The header of the second one fails, and its footer names this.
        ->and(finProtectorFindings($result, Widgets\Totals::class))->toBe([]);
});

it('leaves out a widget the config names under exclude, and lists one that only the config asks for', function (): void {
    Filament::getPanel('staff')->pages([Pages\SalesPage::class]);
    config()->set('fin-protector.exclude', [Widgets\Totals::class]);
    config()->set('fin-protector.overrides', [Widgets\Clock::class => ['label' => 'Office clock']]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, Widgets\Totals::class, 'staff'))->toBeNull()
        ->and(finProtectorEntity($result, Widgets\Clock::class, 'staff')->label)->toBe('Office clock')
        ->and(finProtectorEntity($result, Widgets\Clock::class, 'staff')->pages)->toBe([Pages\SalesPage::class])
        ->and(array_filter($result->findings, fn ($finding): bool => in_array($finding->subject, [Widgets\Totals::class, Widgets\Clock::class], true)))->toBe([]);
});

it('asks no page of a panel that is left out', function (): void {
    Filament::getPanel('staff')->pages([Pages\NeedsRecord::class]);
    config()->set('fin-protector.exclude_panels', ['staff']);

    expect(finProtectorEntity(finProtectorDiscover(), Widgets\Totals::class, 'staff'))->toBeNull()
        ->and(finProtectorFindings(finProtectorDiscover(), Pages\NeedsRecord::class))->toBe([]);
});

it('asks no page for its widgets where a widget or a page asks for its own key', function (): void {
    Filament::getPanel('staff')->pages([Pages\CountsItself::class, Pages\SalesPage::class]);
    Filament::setCurrentPanel(Filament::getPanel('staff'));
    Pages\CountsItself::$asked = 0;

    expect(Widgets\Totals::permissionKey())->toBe('totals.view')
        ->and(Pages\SalesPage::permissionKey('export'))->toBe('sales-page.export')
        ->and(Pages\SalesPage::canAccess())->toBeFalse()
        ->and(Pages\CountsItself::$asked)->toBe(0);

    // The registry asks it once, however much is read from it.
    FinProtector::keys();
    FinProtector::entities();

    expect(Pages\CountsItself::$asked)->toBe(1);
});

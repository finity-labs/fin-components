<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Infolists\Components\PermissionsEntry;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Resources\BillsResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Resources\ReceiptsResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesEveryOrderKey;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * A widget only pages and resources show has no row in the role editor. Its
 * boxes stand in the row of each of those, below the row's own, with its
 * name.
 */

/**
 * The rows of the staff panel by their class, each with its boxes as
 * [key or null, label] and the group it is in.
 *
 * @param  array<string, mixed>|null  $tree
 *
 * @return array<string, array<string, mixed>>
 */
function finProtectorStaffRows(?array $tree = null): array
{
    $tree ??= app(PermissionTree::class)->for('web');
    $rows = [];

    foreach ($tree['sections'] as $section) {
        foreach ($section['label'] === 'Staff panel' ? $section['groups'] : [] as $group) {
            foreach ($group['rows'] as $row) {
                $row['boxes'] = array_map(fn (array $box): array => count($box) === 2 ? [$tree['keys'][$box[0]], $tree['labels'][$box[1]]] : [null, $tree['labels'][$box[1]]], $row['boxes']);
                $rows[$row['class'] ?? $row['label']] = [...$row, 'group' => $group['label']];
            }
        }
    }

    return $rows;
}

it('draws the boxes of a page\'s widgets in the page\'s row, below its own, each with the widget\'s name', function (): void {
    Filament::getPanel('staff')->pages([Pages\SalesPage::class]);

    $rows = finProtectorStaffRows();
    $sales = $rows[Pages\SalesPage::class];

    expect($sales['boxes'])->toBe([
        ['sales-page.view', 'View'],
        ['sales-page.export', 'Export'],
        // One permission: the name alone. More than one: every box says its own.
        ['totals.view', 'Totals'],
        ['top-customers.view', 'Top customers: View'],
        ['top-customers.refresh', 'Top customers: Refresh'],
    ])
        ->and($sales['widgets'])->toBe(['type' => 'widget', 'from' => 2])
        ->and($sales['type'])->toBe('page')
        ->and($sales['group'])->toBe('Reports')
        ->and($rows)->not->toHaveKeys([Widgets\Totals::class, Widgets\TopCustomers::class]);
});

it('draws a widget on two pages in both rows as one key, and each row says so', function (): void {
    Filament::getPanel('staff')->pages([Pages\SalesPage::class, Pages\TaxPage::class]);

    $tree = app(PermissionTree::class)->for('web');
    $rows = finProtectorStaffRows($tree);

    expect($rows[Pages\TaxPage::class]['boxes'])->toBe([['tax-page.view', 'View'], ['totals.view', 'Totals']])
        ->and($rows[Pages\SalesPage::class]['boxes'])->toContain(['totals.view', 'Totals'])
        ->and(array_keys($tree['keys'], 'totals.view', true))->toHaveCount(1)
        ->and($rows[Pages\SalesPage::class]['shared'])->toBe(['The same permission as Tax report: Totals'])
        ->and($rows[Pages\TaxPage::class]['shared'])->toBe(['The same permission as Sales report: Totals']);
});

it('draws the widgets of a dashboard\'s own list in the dashboard\'s row', function (): void {
    Filament::getPanel('staff')->pages([Pages\Board::class]);

    expect(finProtectorStaffRows()[Pages\Board::class]['boxes'])->toBe([['board.view', 'View'], ['board-notes.view', 'Notes']]);
});

it('keeps the row of a widget the panel lists too, and draws no box of it on the page', function (): void {
    Filament::getPanel('staff')->pages([Pages\TaxPage::class])->widgets([Widgets\Totals::class]);

    $rows = finProtectorStaffRows();

    expect($rows[Widgets\Totals::class]['boxes'])->toBe([['totals.view', 'View']])
        ->and($rows[Widgets\Totals::class]['type'])->toBe('widget')
        ->and($rows[Pages\TaxPage::class]['boxes'])->toBe([['tax-page.view', 'View']])
        ->and($rows[Pages\TaxPage::class])->not->toHaveKeys(['widgets', 'notes']);
});

it('draws the boxes of a resource\'s widgets in the resource\'s row, the ones it names and the ones on its pages, and gives them no column', function (): void {
    Filament::getPanel('staff')->resources([BillsResource::class, ReceiptsResource::class]);

    $rows = finProtectorStaffRows();

    expect($rows[BillsResource::class]['boxes'])->toBe([['thing.viewAny', 'List'], ['unpaid.view', 'Unpaid'], ['totals.view', 'Totals']])
        ->and($rows[BillsResource::class]['widgets'])->toBe(['type' => 'widget', 'from' => 1])
        ->and($rows[BillsResource::class]['group'])->toBe('Money')
        ->and($rows[BillsResource::class]['places'])->toBe([0])
        ->and($rows[ReceiptsResource::class]['boxes'])->toBe([
            ['order.viewAny', 'List'],
            ['order.delete', 'Delete'],
            ['order.send', 'Send'],
            ['totals.view', 'Totals'],
            ['top-customers.view', 'Top customers: View'],
            ['top-customers.refresh', 'Top customers: Refresh'],
        ])
        ->and($rows[ReceiptsResource::class]['widgets']['from'])->toBe(3)
        // A place for each box of its own, and none for a widget's.
        ->and($rows[ReceiptsResource::class]['places'])->toBe([0, 4, -1])
        ->and($rows)->not->toHaveKeys([Widgets\Unpaid::class, Widgets\Totals::class, Widgets\TopCustomers::class]);
});

it('draws a widget on a resource and on a page, or on two resources, in each of the rows as one key, and each row says so', function (): void {
    Filament::getPanel('staff')->resources([BillsResource::class])->pages([Pages\TaxPage::class]);

    $rows = finProtectorStaffRows();

    expect($rows[BillsResource::class]['boxes'])->toContain(['totals.view', 'Totals'])
        ->and($rows[Pages\TaxPage::class]['boxes'])->toBe([['tax-page.view', 'View'], ['totals.view', 'Totals']])
        ->and($rows[BillsResource::class]['shared'])->toContain('The same permission as Tax report: Totals')
        ->and($rows[Pages\TaxPage::class]['shared'])->toBe(['The same permission as Bills: Totals'])
        ->and($rows)->not->toHaveKey(Widgets\Totals::class);

    Filament::getPanel('staff')->resources([ReceiptsResource::class]);
    FinProtector::forget();
    $tree = app(PermissionTree::class)->for('web');
    $rows = finProtectorStaffRows($tree);

    // One line names all the rows that have it.
    expect($rows[ReceiptsResource::class]['boxes'])->toContain(['totals.view', 'Totals'])
        ->and($rows[ReceiptsResource::class]['shared'])->toContain('The same permission as Bills and Tax report: Totals')
        ->and($rows[BillsResource::class]['shared'])->toContain('The same permission as Receipts and Tax report: Totals')
        ->and(array_keys($tree['keys'], 'totals.view', true))->toHaveCount(1);
});

it('keeps the row of a widget the panel lists too, and draws no box of it in the resource\'s row', function (): void {
    Filament::getPanel('staff')->resources([BillsResource::class])->widgets([Widgets\Unpaid::class]);

    $rows = finProtectorStaffRows();

    expect($rows[Widgets\Unpaid::class]['boxes'])->toBe([['unpaid.view', 'View']])
        ->and($rows[Widgets\Unpaid::class]['group'])->toBe('Dashboard')
        ->and($rows[BillsResource::class]['boxes'])->toBe([['thing.viewAny', 'List'], ['totals.view', 'Totals']]);
});

it('draws no widget of a resource that is left out, and still draws one a page shows too on that page', function (): void {
    Filament::getPanel('staff')->resources([BillsResource::class])->pages([Pages\TaxPage::class]);
    config()->set('fin-protector.exclude', [BillsResource::class]);

    $tree = app(PermissionTree::class)->for('web');
    $rows = finProtectorStaffRows($tree);

    expect($rows)->not->toHaveKeys([BillsResource::class, Widgets\Unpaid::class, Widgets\Totals::class])
        ->and($tree['keys'])->not->toContain('unpaid.view')
        ->and($rows[Pages\TaxPage::class]['boxes'])->toBe([['tax-page.view', 'View'], ['totals.view', 'Totals']]);
});

it('gives a resource\'s widget a row of its own in the resource\'s group where the resource has no permission and so no row', function (): void {
    Filament::getPanel('staff')->resources([BillsResource::class]);
    config()->set('fin-protector.overrides', [BillsResource::class => ['only' => []]]);

    $rows = finProtectorStaffRows();

    expect($rows)->not->toHaveKey(BillsResource::class)
        ->and($rows[Widgets\Unpaid::class]['boxes'])->toBe([['unpaid.view', 'View']])
        ->and($rows[Widgets\Unpaid::class]['group'])->toBe('Money');
});

it('leaves the box in the row where the widget declares a group, and puts the widget there where it has a row', function (): void {
    Filament::getPanel('staff')->resources([BillsResource::class])->pages([Pages\SalesPage::class, Pages\PlainPage::class]);
    config()->set('fin-protector.overrides', [
        Widgets\Unpaid::class => ['group' => 'Traffic'],
        Widgets\TopCustomers::class => ['group' => 'Traffic'],
        Widgets\Visits::class => ['group' => 'Traffic'],
    ]);

    $rows = finProtectorStaffRows();

    expect(array_column($rows[BillsResource::class]['boxes'], 1))->toBe(['List', 'Unpaid', 'Totals'])
        ->and(array_column($rows[Pages\SalesPage::class]['boxes'], 1))->toBe(['View', 'Export', 'Totals', 'Top customers: View', 'Top customers: Refresh'])
        ->and(array_keys(array_filter($rows, fn (array $row): bool => $row['group'] === 'Traffic')))->toBe([Widgets\Visits::class]);
});

it('puts the permissions of one widget in the order of a row\'s: Filament\'s own, then the added ones', function (): void {
    Filament::getPanel('staff')->pages([Pages\TaxPage::class]);
    config()->set('fin-protector.overrides', [Widgets\Totals::class => ['add' => ['refresh', 'delete']]]);

    expect(array_column(finProtectorStaffRows()[Pages\TaxPage::class]['boxes'], 1))->toBe(['View', 'Totals: View', 'Totals: Delete', 'Totals: Refresh']);
});

it('gives a widget a row of its own where no page that shows it has one', function (): void {
    Filament::getPanel('staff')->pages([Pages\PlainPage::class]);

    $rows = finProtectorStaffRows();

    expect($rows[Widgets\Visits::class]['boxes'])->toBe([['visits.view', 'View']])
        ->and($rows[Widgets\Visits::class]['group'])->toBe('Reports')
        ->and($rows)->not->toHaveKey(Pages\PlainPage::class);

    // Put on a page that has one, it is there and has no row.
    Filament::getPanel('staff')->pages([Pages\Heir::class]);
    FinProtector::forget();
    $rows = finProtectorStaffRows();

    expect($rows)->not->toHaveKey(Widgets\Visits::class)
        ->and($rows[Pages\Heir::class]['boxes'])->toContain(['visits.view', 'Visits']);
});

it('gives each panel the widgets of its own pages', function (): void {
    Filament::getPanel('staff')->pages([Pages\TaxPage::class]);
    Filament::getPanel('admin')->pages([Pages\PlainPage::class])->widgets([Widgets\Totals::class]);

    expect(finProtectorStaffRows()[Pages\TaxPage::class]['boxes'])->toContain(['totals.view', 'Totals'])
        ->and(finProtectorStaffRows()[Pages\TaxPage::class]['shared'])->toBe(['Totals is shared with the Admin panel'])
        ->and(finProtectorStaffRows())->not->toHaveKey(Widgets\Visits::class);
});

it('marks a widget\'s box and the page apart, whichever of the two nothing asks for', function (): void {
    Filament::getPanel('staff')->pages([Pages\SalesPage::class, Pages\TaxPage::class]);

    $rows = finProtectorStaffRows();

    // The page asks, and so does Totals. Nothing asks for Top customers.
    expect($rows[Pages\SalesPage::class])->not->toHaveKey('mark')
        ->and($rows[Pages\SalesPage::class]['notes'])->toBe([3 => ['description' => 'The ten that bought most', 'mark' => 'unenforced']])
        // Nothing asks for the page, and its widget asks.
        ->and($rows[Pages\TaxPage::class]['mark'])->toBe('unenforced')
        ->and($rows[Pages\TaxPage::class])->not->toHaveKey('notes');
});

it('says of a resource\'s row what its policy says, and of a widget\'s box in it what the widget says', function (): void {
    Filament::getPanel('staff')->resources([BillsResource::class, ReceiptsResource::class]);
    Gate::policy(Order::class, NamesEveryOrderKey::class);
    config()->set('fin-protector.overrides', [ReceiptsResource::class => ['only' => ['viewAny'], 'add' => []]]);

    $rows = finProtectorStaffRows();

    // Bills: a model with no policy, and widgets that ask for their keys.
    expect($rows[BillsResource::class]['mark'])->toBe('none')
        ->and($rows[BillsResource::class])->not->toHaveKey('notes')
        // Receipts: a policy that asks for its key, and one widget nothing asks for.
        ->and($rows[ReceiptsResource::class])->not->toHaveKey('mark')
        ->and($rows[ReceiptsResource::class]['notes'])->toBe([2 => ['description' => 'The ten that bought most', 'mark' => 'unenforced']]);
});

it('draws a widget\'s key that can be no permission as a box nobody can tick, with its reason', function (): void {
    Filament::getPanel('staff')->pages([Pages\TaxPage::class]);
    config()->set('fin-protector.overrides', [Widgets\Totals::class => ['keys' => ['view' => 'bad|key']]]);

    $tree = app(PermissionTree::class)->for('web');
    $row = finProtectorStaffRows($tree)[Pages\TaxPage::class];

    expect($row['boxes'])->toBe([['tax-page.view', 'View'], [null, 'Totals']])
        ->and($row['widgets']['from'])->toBe(1)
        ->and($tree['keys'])->not->toContain('bad|key');
});

it('tells two widgets of one name on one page apart by their classes', function (): void {
    Filament::getPanel('staff')->pages([Pages\SalesPage::class]);
    config()->set('fin-protector.overrides', [Widgets\TopCustomers::class => ['label' => 'Totals']]);

    expect(array_column(finProtectorStaffRows()[Pages\SalesPage::class]['boxes'], 1))->toBe([
        'View', 'Export', 'Totals ('.Widgets\Totals::class.')', 'Totals ('.Widgets\TopCustomers::class.'): View', 'Totals ('.Widgets\TopCustomers::class.'): Refresh',
    ]);
});

it('sends the row of a page or a resource with no such widget as it was, without a field more', function (): void {
    // The one widget of these panels that only a resource shows.
    config()->set('fin-protector.exclude', [PostStats::class]);

    $rows = array_merge(...array_merge(...array_map(fn (array $section): array => array_map(fn (array $group): array => $group['rows'], $section['groups']), app(PermissionTree::class)->for('web')['sections'])));

    expect($rows)->not->toBeEmpty();

    foreach ($rows as $row) {
        expect($row)->not->toHaveKeys(['widgets', 'notes']);
    }
});

it('offers widgets in the type filter where they stand in other rows only', function (): void {
    $types = fn (): array => app(PermissionTree::class)->for('backoffice')['types'];

    expect($types())->not->toContain('widget');

    Filament::getPanel('backoffice')->pages([Pages\TaxPage::class]);
    FinProtector::forget();

    expect($types())->toContain('page', 'widget');
});

it('gives the box of a widget a line of its own in every layout, below the row\'s own', function (): void {
    $views = dirname(__DIR__, 3).'/resources/views/partials/layouts/';
    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');

    foreach (['matrix' => 'basis-full', 'list' => 'basis-full', 'cards' => 'col-span-full'] as $layout => $line) {
        // The boxes of a row that is one box have no such line: a page with a widget's box is never one.
        preg_match_all('/<div[^\n]*\bdata-boxes\b[^\n]*>/', (string) file_get_contents($views.$layout.'.blade.php'), $elements);

        expect($elements[0])->toHaveCount(1)
            ->and($elements[0][0])->toContain('[&>[data-widget]]:'.$line)
            // The name's width and no more ticks the box.
            ->toContain('[&>[data-widget]]:justify-items-start');
    }

    // In the table a resource's are in a row under its cells, one a line, and the name stands beside both.
    $matrix = (string) file_get_contents($views.'matrix.blade.php');
    preg_match('#<template x-ref="widget-row">(.*?)</template>#s', $matrix, $template);

    expect($template[1] ?? '')->toMatch('/<div class="grid justify-items-start [^"]*" data-widgets><\/div>/')
        ->and(substr_count($template[1] ?? '', '<td'))->toBe(1)
        ->and($script)->toContain('widgets.firstElementChild.colSpan = 1 + group.columns.length', 'cells.firstElementChild.rowSpan = 2', 'cells.after(widgets)');

    // The script says which boxes they are, and names no class.
    expect($script)->toContain('} else if (boxIndex >= row.widgets?.from) {'."\n".str_repeat(' ', 24)."// The box of a widget stands on a line of its own.\n".str_repeat(' ', 24)."cell.dataset.widget = ''\n".str_repeat(' ', 24).'lines.append(cell)')
        ->toContain('row.notes?.[boxIndex]')
        ->toContain('types.includes(own.widgets?.type) ? own.widgets.from : undefined');
});

it('saves the box of a page\'s or a resource\'s widget like any other, and shows it on the view page', function (): void {
    Filament::getPanel('staff')->resources([BillsResource::class])->pages([Pages\SalesPage::class, Pages\TaxPage::class]);
    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.com']));
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])
        ->fillForm(['permissions' => ['totals.view', 'tax-page.view', 'unpaid.view']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['tax-page.view', 'totals.view', 'unpaid.view']);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $view = Livewire::test(ViewRole::class, ['record' => $role->getKey()])->assertOk();
    $entries = array_values(array_filter($view->instance()->getSchema('infolist')->getFlatComponents(withHidden: true), fn (object $component): bool => $component instanceof PermissionsEntry));

    expect(finProtectorStaffRows($entries[0]->getTree())[Pages\TaxPage::class]['boxes'])->toBe([['tax-page.view', 'View'], ['totals.view', 'Totals']]);
});

<?php

declare(strict_types=1);

use Acme\Audit\Resources\Entries\EntryResource;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Forms\Components\PermissionsField;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.com']));
    $this->role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
});

/**
 * What each filter offers, in its order: [value, name] for every checkbox the view hands Filament.
 *
 * @return array<string, list<array{0: string, 1: string}>>
 */
function finProtectorFilterOptions(string $html): array
{
    preg_match_all('/<input\b([^>]*)>\s*<span class="fi-dropdown-list-item-label">(.*?)<\/span>/s', $html, $options, PREG_SET_ORDER);

    $filters = [];

    foreach ($options as [, $attributes, $name]) {
        preg_match('/x-model="([^"]*)"/', $attributes, $model);
        preg_match('/\bvalue="([^"]*)"/', $attributes, $value);

        $filters[$model[1] ?? '-'][] = [html_entity_decode($value[1] ?? '-', ENT_QUOTES), html_entity_decode(trim($name), ENT_QUOTES)];
    }

    return $filters;
}

it('opens on the tab of the panel the page is in, and on the first tab where that panel has none', function (): void {
    $page = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()]);
    $field = $page->instance()->form->getFlatFields()['permissions'];

    expect(array_column($field->getTree()['sections'], 'panel'))->toBe(['admin', 'staff', 'roles'])
        ->and($field->getOpenTab())->toBe(2);

    $page->assertSeeHtml('openTab: 2,');

    Filament::setCurrentPanel(Filament::getPanel('staff'));
    expect($field->getOpenTab())->toBe(1);

    // A panel on another guard has no tab in this tree.
    Filament::setCurrentPanel(Filament::getPanel('backoffice'));
    expect($field->getOpenTab())->toBe(0);

    Filament::setCurrentPanel(null);
    expect($field->getOpenTab())->toBe(0);
});

it('draws a tab bar, named by the field, only when the tree has more than one section, and then reads each section\'s heading aloud only', function (): void {
    $view = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/partials/permission-tree.blade.php');
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match('/<h3 class="([^"]*)" x-text="section.label"/', $html, $heading);

    // What the package hands Filament's tabs, read where it is written: how Filament prints it is Filament's.
    expect(substr_count($view, '<x-filament::tabs :label="$fieldLabel" data-fin-protector-tabs>'))->toBe(1)
        ->and($html)->toContain('data-fin-protector-field-name>Permissions</span>')
        ->and($html)->toContain('data-fin-protector-tabs')
        ->and($html)->toMatch('/data-fin-protector-tab(?![\w-])/')
        ->and($heading[1] ?? '')->toBe('fi-sr-only');

    // The same field over a tree of one section.
    $field = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->instance()->form->getFlatFields()['permissions'];
    $tree = $field->getTree();
    $tree['sections'] = [$tree['sections'][0]];

    $one = view('fin-protector::partials.permission-tree', [
        'tree' => $tree,
        'collisions' => [],
        'findings' => [],
        'isShowingDeclarationMistakes' => false,
        'unlisted' => [],
        'fieldLabel' => 'Permissions',
        'state' => '[]',
        'isDisabled' => false,
        'isReadOnly' => false,
        'openUpTo' => 500,
        'openTab' => 0,
        'layout' => TreeLayout::Matrix,
        'compact' => false,
        'key' => 'one',
    ])->render();

    preg_match('/<h3 class="([^"]*)" x-text="section.label"/', $one, $heading);

    expect($one)->not->toContain('data-fin-protector-tab')
        ->and($heading[1] ?? '')->toContain('font-semibold')
        ->and($heading[1] ?? '')->not->toContain('fi-sr-only');
});

it('keeps every tab in its place: none is hidden, one a search or a filter leaves no match is dimmed, and its badge keeps the width of its section\'s count of keys', function (): void {
    $view = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/partials/permission-tree.blade.php');
    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');

    // What the package hands Filament's tab item, read where it is written: how Filament prints it is Filament's.
    preg_match('/<x-filament::tabs\.item\b(.*?)>/s', $view, $item);
    preg_match('/<x-slot name="badge">(.*?)<\/x-slot>/s', $view, $badge);
    preg_match('/<p[^>]*data-fin-protector-empty[^>]*>(.*?)<\/p>/s', $view, $status);
    preg_match('/\n        isOpenTabEmpty\(\) \{(.*?)\n        \},/s', $script, $method);

    expect(substr_count($view, '<x-filament::tabs.item'))->toBe(1)
        ->and($item[1] ?? '')->toContain('alpine-active="tab === sectionIndex"')
        ->and($item[1] ?? '')->not->toContain('x-show')
        // Filament's item binds its own class: the dimming is a style of its own.
        ->and($item[1] ?? '')->not->toContain('x-bind:class')
        ->and($item[1] ?? '')->toContain('x-bind:style="isShown(scopes.sections[sectionIndex]) ? \'\' : \'opacity: 0.45\'"')
        // The count it reads and its widest, its section's count of keys, stand in one cell.
        ->and($badge[1] ?? '')->toMatch('/<span class="inline-grid tabular-nums">\s*<span x-text="badge\(sectionIndex\)" class="col-start-1 row-start-1" data-fin-protector-badge><\/span>\s*<span x-text="scopes\.sections\[sectionIndex\]\.keys\.length" class="invisible col-start-1 row-start-1" aria-hidden="true"><\/span>\s*<\/span>/')
        // A section stays on its tab: a click on a dimmed tab opens it.
        ->and($view)->toContain('<section class="grid grid-cols-1 gap-y-2" x-show="tab === sectionIndex" data-fin-protector-section>')
        // The status line speaks for the open tab, and not only for the whole tree.
        ->and($status[1] ?? '')->toContain('<span x-show="isOpenTabEmpty()" x-cloak>')
        ->and($method[1] ?? '')->toContain('this.isSearching()')
        ->and($method[1] ?? '')->toContain('this.scopes.sections[this.tab]');
});

it('offers in the type filter the types the tree has and in the package filter its packages, the app first, each in the package\'s words', function (): void {
    Filament::getPanel('staff')->resources([EntryResource::class]);
    FinProtector::forget();

    $filters = finProtectorFilterOptions(Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html());

    expect(__('fin-protector::editor.filters.types.custom'))->toBe('Custom permission')
        ->and(__('fin-protector::editor.filters.app'))->toBe('App')
        ->and($filters)->toBe([
            'types' => [
                ['resource', __('fin-protector::editor.filters.types.resource')],
                ['page', __('fin-protector::editor.filters.types.page')],
                ['widget', __('fin-protector::editor.filters.types.widget')],
                ['custom', __('fin-protector::editor.filters.types.custom')],
            ],
            'packages' => [
                ['', __('fin-protector::editor.filters.app')],
                ['audit', 'audit'],
            ],
        ]);
});

it('names each filter in the package\'s words and reads Filament\'s own word for all while nothing in it is ticked, else a gray badge with how many are, in one width', function (): void {
    $view = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/partials/permission-tree.blade.php');
    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');
    $page = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()]);
    $html = $page->html();
    $tree = $page->instance()->form->getFlatFields()['permissions']->getTree();

    // What the package hands Filament, read where it is written: how Filament prints a badge is Filament's.
    preg_match('/<x-slot name="trigger">(.*?)<\/x-slot>/s', $view, $trigger);

    expect(__('filament-tables::table.filters.multi_select.placeholder'))->toBe('All')
        ->and(__('fin-protector::editor.filters.type'))->toBe('Type')
        ->and(__('fin-protector::editor.filters.package'))->toBe('Package')
        ->and(substr_count($html, 'data-fin-protector-filter="types"'))->toBe(1)
        ->and(substr_count($html, 'data-fin-protector-filter="packages"'))->toBe(1)
        ->and($html)->toMatch('/>\s*Type\s*</')
        ->and($html)->toMatch('/>\s*Package\s*</')
        // "All", the badge with the count, and the badge at the count of the choices, all three in one cell, the last one never seen.
        ->and($trigger[1] ?? '')->toMatch('/<span class="fi-select-input-value-label inline-grid" data-fin-protector-filter-value>\s*'
            .'<span x-bind:class="\{ invisible: ticked\(\{\{ \$filter \}\}\) > 0 \}" class="col-start-1 row-start-1">\{\{ \$all \}\}<\/span>\s*'
            .'<span x-bind:class="\{ invisible: ticked\(\{\{ \$filter \}\}\) === 0 \}" class="invisible col-start-1 row-start-1">\s*<x-filament::badge size="sm" color="gray"><span x-text="ticked\(\{\{ \$filter \}\}\)" class="tabular-nums"><\/span><\/x-filament::badge>\s*<\/span>\s*'
            .'<span class="invisible col-start-1 row-start-1" aria-hidden="true" data-fin-protector-filter-sizer>\s*<x-filament::badge size="sm" color="gray"><span class="tabular-nums">\{\{ count\(\$options\) \}\}<\/span><\/x-filament::badge>\s*<\/span>\s*'
            .'<\/span>/')
        // Stacked forms keep their place: none is taken out of the layout.
        ->and($trigger[1] ?? '')->not->toContain('x-show')
        // On the page, each filter's own: Filament's word for all, and the count of what it offers.
        ->and(substr_count($html, '<span x-bind:class="{ invisible: ticked(types) > 0 }" class="col-start-1 row-start-1">All</span>'))->toBe(1)
        ->and(substr_count($html, '<span x-bind:class="{ invisible: ticked(packages) > 0 }" class="col-start-1 row-start-1">All</span>'))->toBe(1)
        ->and(substr_count($html, 'x-text="ticked(types)"'))->toBe(1)
        ->and(substr_count($html, 'x-text="ticked(packages)"'))->toBe(1)
        ->and(preg_match_all('/data-fin-protector-filter-sizer>.*?<span class="tabular-nums">(\d+)<\/span>/s', $html, $sizers))->toBe(2)
        ->and(array_map(intval(...), $sizers[1]))->toBe([count($tree['types']), count($tree['packages'])])
        // The ticked names are only in the dropdown.
        ->and($script)->not->toContain('chosen(')
        ->and($script)->toMatch('/\n        ticked\(values\) \{\n            return values\.length\n        \},/');
});

it('binds both filters to the script alone, so a tick in one sends nothing, and keeps them where the field is disabled', function (): void {
    RoleFormResource::$configureField = fn (PermissionsField $field): PermissionsField => $field->disabled();

    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match_all('/<input\b[^>]*x-model="(?:types|packages)"[^>]*>/', $html, $inputs);

    expect($inputs[0])->toHaveCount(5)
        ->and(implode('', $inputs[0]))->not->toContain('wire:')
        ->and(implode('', $inputs[0]))->not->toContain('disabled')
        ->and($html)->toContain('data-fin-protector-filter="types"')
        ->and($html)->toContain('data-fin-protector-filter="packages"');
});

it('keeps the width of every link whose text changes: both texts stand in its one cell, the one not shown invisible and not read', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match_all('/<span class="invisible col-start-1 row-start-1" aria-hidden="true">(.*?)<\/span>/', $html, $sizers);

    // The role's link, a section's, its Open all, and a group's.
    expect(substr_count($html, 'data-fin-protector-width'))->toBe(4)
        ->and($sizers[1])->toBe(['Select all', 'Deselect all', 'Select all', 'Deselect all', 'Open all', 'Close all', 'Select all', 'Deselect all'])
        ->and(substr_count($html, '<span class="col-start-1 row-start-1" '))->toBe(4);
});

it('keeps the width of every count and reads its figures left to right in every language: the figures are not read aloud, a sentence is in their place, and one invisible sizer stands at the widest figures', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match_all(
        '/<span class="([^"]*)" data-fin-protector-count-width>\s*'
        .'<span x-text="count\(([^"]*)\)" class="col-start-1 row-start-1" dir="ltr" aria-hidden="true" data-fin-protector-count="(\w+)"><\/span>\s*'
        .'<span x-text="widest\(\)" class="invisible col-start-1 row-start-1" dir="ltr" aria-hidden="true"><\/span>\s*'
        .'<span x-text="sentence\(([^"]*)\)" class="fi-sr-only"><\/span>\s*'
        .'<\/span>/',
        $html,
        $cells,
        PREG_SET_ORDER,
    );

    // The role's count, a section's and a group's, each written once: Alpine repeats the last two per tab and per group.
    expect(substr_count($html, 'data-fin-protector-count='))->toBe(3)
        ->and(substr_count($html, 'data-fin-protector-count-width'))->toBe(3)
        ->and(array_column($cells, 3))->toBe(['all', 'section', 'group'])
        ->and(array_column($cells, 2))->toBe(['scopes.all', 'scopes.sections[sectionIndex]', 'scopes.groups[group.id]'])
        // The sentence speaks for the same scope as the figures beside it.
        ->and(array_column($cells, 4))->toBe(array_column($cells, 2))
        // One sizer to a cell, at one form.
        ->and(substr_count($html, 'widest('))->toBe(3)
        ->and(array_map(fn (string $classes): array => array_values(array_intersect(explode(' ', $classes), ['inline-grid', 'tabular-nums'])), array_column($cells, 1)))->toBe(array_fill(0, 3, ['inline-grid', 'tabular-nums']));
});

it('keeps the page\'s scrollbar in its place while the tree is in the page, so a tab or a filter that makes the page shorter than the window moves nothing sideways', function (): void {
    $view = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/partials/permission-tree.blade.php');
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match('/<div class="(fin-protector-permissions\b[^"]*)">/', $html, $root);

    expect(explode(' ', $root[1] ?? ''))->toContain('[html:has(&)]:[scrollbar-gutter:stable]')
        ->and(substr_count($view, 'scrollbar-gutter'))->toBe(1);
});

it('draws the tree\'s root, the tree and each section as a grid of one column that may shrink below its widest table, in both spacings on the edit and the view page, and lets a class name break in its line', function (): void {
    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');

    // The words of each part that keep it in its column, read from the page as the field or the entry draws it.
    $words = function (string $html): array {
        preg_match('/<div class="(fin-protector-permissions\b[^"]*)">/', $html, $root);
        preg_match('/<div\b[^>]*data-fin-protector-tree[^>]*>/s', $html, $tree);
        preg_match('/\bclass="([^"]*)"/', $tree[0] ?? '', $treeClass);
        preg_match_all('/<section class="([^"]*)"[^>]*data-fin-protector-section>/', $html, $sections);
        preg_match('/<p class="([^"]*)" data-fin-protector-note="class"><\/p>/', finProtectorTemplate($html, 'source'), $source);

        $kept = fn (string $classes, array $wanted): string => implode(' ', array_values(array_intersect($wanted, finProtectorClassWords($classes))));

        return [
            'root' => $kept($root[1] ?? '', ['grid', 'grid-cols-1']),
            'tree' => $kept($treeClass[1] ?? '', ['grid', 'grid-cols-1']),
            'sections' => array_values(array_unique(array_map(fn (string $classes): string => $kept($classes, ['grid', 'grid-cols-1']), $sections[1]))),
            'class line' => $kept($source[1] ?? '', ['font-mono', 'break-all']),
        ];
    };

    $seen = [];

    foreach ([false, true] as $compact) {
        config(['fin-protector.editor.compact' => $compact]);
        $seen['edit'.($compact ? ', compact' : '')] = $words(Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html());
    }

    // The package's own View page, on the panel that carries the plugin.
    Gate::policy(Role::class, OpenRolePolicy::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    foreach ([false, true] as $compact) {
        config(['fin-protector.editor.compact' => $compact]);
        $seen['view'.($compact ? ', compact' : '')] = $words(Livewire::test(ViewRole::class, ['record' => $this->role->getKey()])->assertOk()->html());
    }

    expect($seen)->toBe(array_fill_keys(['edit', 'edit, compact', 'view', 'view, compact'], [
        'root' => 'grid grid-cols-1',
        'tree' => 'grid grid-cols-1',
        'sections' => ['grid grid-cols-1'],
        'class line' => 'font-mono break-all',
    ]))
        // Both are class names, which only the views write.
        ->and($script)->not->toContain('grid-cols-1')
        ->and($script)->not->toContain('break-all');
});

it('keeps one template for the line under a row that says why a box cannot be ticked: the box\'s label in medium weight, then the reason, each in Filament\'s gray with its dark partner and nothing but a space between them, which every layout shares on the edit and the view page', function (TreeLayout $layout): void {
    config(['fin-protector.editor.layout' => $layout->value]);

    $partials = dirname(__DIR__, 3).'/resources/views/partials';
    $file = $partials.'/layouts/'.$layout->value.'.blade.php';
    $own = is_file($file) ? (string) file_get_contents($file) : '';

    $pages = [
        'edit' => Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html(),
        'view' => finProtectorDrawnTree($this->role, $layout, false, true),
    ];

    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');

    preg_match('/\n        draw\(container, group, isOpen\) \{(.*?)\n        \},\n/s', $script, $draw);

    $draw = $draw[1] ?? '';
    $boxes = (int) strpos($draw, 'row.boxes.forEach((box, boxIndex) => {');

    // One template, in the tree's partial, beside the reason a box keeps where its row has no lines under it.
    expect(substr_count((string) file_get_contents($partials.'/permission-tree.blade.php'), '<template x-ref="reason-line">'))->toBe(1)
        ->and(substr_count($own, '<template x-ref="reason-line">'))->toBe(0)
        // The script fills it where the row has lines under it, and puts the row's lines in, and names them as the row's, once its boxes are filled.
        ->and($script)->toContain("this.\$refs['reason-line']", "querySelector('[data-fin-protector-reason-label]').textContent = tree.labels[box[1]]")
        ->and($draw)->toContain('this.fill(cell, box, id, boxIndex, under === notes ? null : under)')
        ->and($boxes)->toBeGreaterThan(0)
        ->and(strpos($draw, 'below.append(...under)'))->toBeGreaterThan($boxes)
        ->and(strpos($draw, 'cells.after(lines)'))->toBeGreaterThan($boxes)
        ->and(strpos($draw, "element.setAttribute('aria-describedby'"))->toBeGreaterThan($boxes)
        ->and(strpos($draw, 'below.remove()'))->toBeGreaterThan($boxes);

    foreach ($pages as $page => $html) {
        preg_match('/^\s*<p class="([^"]*)" data-fin-protector-note="reason">\s*<span class="([^"]*)" data-fin-protector-reason-label><\/span>(\s*)<span class="([^"]*)" data-fin-protector-reason><\/span>\s*<\/p>\s*$/', finProtectorTemplate($html, 'reason-line'), $line);

        expect($line)->not->toBe([], $page)
            ->and(finProtectorClassWords($line[1] ?? ''))->toContain('text-xs')
            // The box's own label first, in medium weight, as a line under a row reads its gray.
            ->and(finProtectorClassWords($line[2] ?? ''))->toContain('font-medium', 'text-gray-500', 'dark:text-gray-400')
            // Then the reason, in the gray and the size the reason beside a box has.
            ->and(finProtectorClassWords($line[4] ?? ''))->toContain('text-gray-500', 'dark:text-gray-400')
            // A space between the two and nothing else: a colon or a dash would be text the languages differ on.
            ->and($line[3] ?? '')->not->toBe('')
            // The reason beside a box stays for a row with no lines under it.
            ->and(finProtectorTemplate($html, 'reason'))->toMatch('/^\s*<p class="text-xs text-gray-500 dark:text-gray-400" data-fin-protector-reason><\/p>\s*$/');
    }
})->with(TreeLayout::cases());

it('gives a row a checkbox of its own in front of its name, named by Filament\'s "Select all" and the row\'s name, in every layout', function (TreeLayout $layout): void {
    config(['fin-protector.editor.layout' => $layout->value]);

    $partials = dirname(__DIR__, 3).'/resources/views/partials';
    $file = $partials.'/layouts/'.$layout->value.'.blade.php';
    $own = is_file($file) ? (string) file_get_contents($file) : '';
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match('/<template x-ref="bulk">(.*?)<\/template>/s', $html, $bulk);
    preg_match_all('/<template x-ref="row">(.*?)<\/template>/s', $html, $rows);

    $row = $rows[1][0] ?? '';

    // The checkbox is one template every layout shares; the place in front of the name is the layout's row's.
    expect(substr_count((string) file_get_contents($partials.'/permission-tree.blade.php'), '<template x-ref="bulk">'))->toBe(1)
        ->and(substr_count($own, '<template x-ref="bulk">'))->toBe(0)
        ->and(substr_count($own, 'data-check'))->toBe(1)
        ->and($bulk[1] ?? '')->toContain('data-fin-protector-bulk="row"')
        ->and($bulk[1] ?? '')->toContain('type="checkbox"')
        ->and($bulk[1] ?? '')->toContain('<span class="fi-sr-only" data-select>Select all</span>')
        ->and($bulk[1] ?? '')->not->toContain('Deselect all')
        // One row template, the configured layout's.
        ->and($rows[1])->toHaveCount(1)
        ->and($row)->toContain('data-check')
        ->and(strpos($row, 'data-check'))->toBeLessThan((int) strpos($row, 'data-label'));
})->with(TreeLayout::cases());

it('keeps each layout\'s row templates in a partial of its own, which the tree\'s partial includes when that layout is set, and no other', function (TreeLayout $layout): void {
    config(['fin-protector.editor.layout' => $layout->value]);

    $partials = dirname(__DIR__, 3).'/resources/views/partials';
    $tree = (string) file_get_contents($partials.'/permission-tree.blade.php');
    $file = $partials.'/layouts/'.$layout->value.'.blade.php';
    $own = is_file($file) ? (string) file_get_contents($file) : '';
    $drawn = new ArrayObject;

    View::composer('fin-protector::partials.layouts.*', function (Illuminate\View\View $view) use ($drawn): void {
        $drawn[] = $view->name();
    });

    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match('/<template x-ref="row">(.*?)<\/template>/s', $html, $row);
    preg_match('/<template x-ref="box">(.*?)<\/template>/s', $html, $box);

    $row = $row[1] ?? '';

    expect(is_file($file))->toBeTrue($file)
        // Only the configured layout's partial is drawn.
        ->and(array_values(array_unique($drawn->getArrayCopy())))->toBe(['fin-protector::partials.layouts.'.$layout->value])
        ->and($tree)->toContain("@include('fin-protector::partials.layouts.'.\$layout->value, [")
        // The tree's partial holds the templates every layout shares, and none of a layout's own.
        ->and($tree)->not->toContain('<template x-ref="rows">')
        ->and($tree)->not->toContain('<template x-ref="row">')
        ->and($tree)->not->toContain('<template x-ref="box">')
        ->and(substr_count($own, '<template x-ref="row">'))->toBe(1)
        ->and(substr_count($own, '<template x-ref="rows">'))->toBe(1)
        ->and(substr_count($own, '<template x-ref="box">'))->toBe(1)
        ->and(substr_count($own, '<template x-ref="custom">'))->toBe(1)
        // The hooks the script and the browser checks find a row by, in every layout.
        ->and($row)->toContain('data-fin-protector-row', 'role="group"', 'data-label', 'data-notes', 'data-boxes', 'data-check')
        ->and(strpos($row, 'data-check'))->toBeLessThan((int) strpos($row, 'data-label'))
        // A box's checkbox stands in its label, so its label names it.
        ->and($box[1] ?? '')->toMatch('/<label\b[^>]*>.*?type="checkbox".*?<span[^>]*data-text><\/span>\s*<\/label>/s');
})->with(TreeLayout::cases());

it('draws each group of the list as one grid that scrolls sideways out of Alpine\'s reach: a fixed column for the names and one for the boxes', function (): void {
    config(['fin-protector.editor.layout' => 'list']);

    preg_match('/^\s*<div class="([^"]*)" x-ignore><\/div>\s*$/', finProtectorTemplate(Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html(), 'rows'), $grid);

    expect($grid)->not->toBe([])
        ->and(finProtectorClassWords($grid[1] ?? ''))->toContain('grid', 'grid-cols-[11rem_minmax(0,1fr)]', 'items-start', 'overflow-x-auto');
});

it('draws a row of the list as a group of its own on its group\'s columns: its checkbox and name in the first, and beside them its boxes on one line that wraps only where the next box does not fit, then a line for the lines under the row', function (): void {
    config(['fin-protector.editor.layout' => 'list']);

    $edit = finProtectorTemplate(Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html(), 'row');
    $view = finProtectorTemplate(finProtectorDrawnTree($this->role, TreeLayout::List, false, true), 'row');

    foreach (['edit' => $edit, 'view' => $view] as $page => $row) {
        preg_match('/^\s*<div role="group" class="([^"]*)" data-fin-protector-row>\s*<div class="[^"]*">(.*?)<\/div>\s*<div class="([^"]*)">\s*<div class="([^"]*)" data-places data-boxes><\/div>\s*<div class="[^"]*" data-under><\/div>\s*<\/div>\s*<\/div>\s*$/s', $row, $parts);

        $name = $parts[2] ?? '';

        expect($parts)->not->toBe([], $page)
            // A row spans its group's grid and stands on the grid's own columns, so the names stand in one column and every row's boxes have the same width to fill.
            ->and(finProtectorClassWords($parts[1] ?? ''))->toContain('col-span-full', 'grid', 'grid-cols-subgrid')
            ->and($name)->toContain('data-label', 'data-notes')
            ->and(strpos($name, 'data-label'))->toBeLessThan((int) strpos($name, 'data-notes'))
            ->and(finProtectorClassWords($parts[3] ?? ''))->toContain('grid', 'min-w-0')
            // One line for the places and the other boxes after them, each as wide as it is, wrapping where the next one does not fit.
            ->and(finProtectorClassWords($parts[4] ?? ''))->toContain('flex', 'flex-wrap', 'items-start')
            // No fixed line of places: the script puts in the group's places.
            ->and($row)->not->toContain('data-line')
            ->and($row)->not->toContain('data-place=');
    }

    // The row's checkbox stands before its name on the edit page, and the view page has none.
    expect(strpos($edit, 'data-check'))->toBeLessThan((int) strpos($edit, 'data-label'))
        ->and($view)->not->toContain('data-check');
});

it('keeps in the list a place, in whose one cell a row\'s box stands over an invisible box for each label the group gives that ability, and nothing in that invisible box a screen reader, the keyboard or the script finds', function (): void {
    config(['fin-protector.editor.layout' => 'list']);

    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();
    $view = finProtectorDrawnTree($this->role, TreeLayout::List, false, true);

    preg_match('/^\s*<div class="([^"]*)" data-place><\/div>\s*$/', finProtectorTemplate($html, 'place'), $place);

    expect($place)->not->toBe([])
        ->and(finProtectorClassWords($place[1] ?? ''))->toContain('grid');

    foreach (['edit' => $html, 'view' => $view] as $page => $drawn) {
        $sizer = finProtectorTemplate($drawn, 'sizer');

        preg_match('/^\s*<div class="([^"]*)">/', finProtectorTemplate($drawn, 'box'), $box);
        preg_match('/^\s*<span class="([^"]*)" aria-hidden="true" data-sizer>(.*)<span><\/span>\s*<\/span>\s*$/s', $sizer, $parts);

        expect($parts)->not->toBe([], $page)
            // The row's box and the invisible ones stand in the place's one cell, so the place is as wide as the widest.
            ->and(finProtectorClassWords($box[1] ?? ''))->toContain('col-start-1', 'row-start-1')
            ->and(finProtectorClassWords($parts[1] ?? ''))->toContain('invisible', 'col-start-1', 'row-start-1', 'flex', 'items-center', 'gap-x-2', 'text-sm')
            // Nothing that a check of the boxes, the script or the keyboard finds: no checkbox, no label, no text of a box, no held mark.
            ->and($sizer)->not->toContain('<input')
            ->and($sizer)->not->toContain('<label')
            ->and($sizer)->not->toContain('data-text')
            ->and($sizer)->not->toContain('data-held')
            ->and($sizer)->not->toContain('data-not-held');
    }

    // The room of Filament's checkbox (size-4) on the edit page, and Filament's icon on the view page, as the box has them.
    expect(finProtectorTemplate($html, 'sizer'))->toMatch('/data-sizer>\s*<span class="size-4 shrink-0"><\/span>\s*<span><\/span>/')
        ->and(finProtectorTemplate($view, 'sizer'))->toMatch('/data-sizer>\s*<span class="fi-in-icon w-auto">\s*<svg\b.*?<\/svg>\s*<\/span>\s*<span><\/span>/s')
        ->and(finProtectorTemplate($html, 'box'))->toMatch('/<label class="flex items-center gap-x-2 text-sm /');
});

it('gives an empty place of the list its width and no height, and puts the space between a row\'s lines on its boxes in place of a row gap, pulled back over the first line, in both spacings on the edit and the view page, so a line of only empty places adds nothing', function (bool $compact): void {
    config(['fin-protector.editor.layout' => 'list', 'fin-protector.editor.compact' => $compact]);

    // The space above a box, and the same pulled back where a row's places and a custom permission's box begin.
    [$space, $pull] = $compact ? ['mt-1', '-mt-1'] : ['mt-4', '-mt-4'];

    $pages = [
        'edit' => Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html(),
        'view' => finProtectorDrawnTree($this->role, TreeLayout::List, $compact, true),
    ];

    foreach ($pages as $page => $html) {
        preg_match('/^\s*<span class="([^"]*)" aria-hidden="true" data-sizer>/', finProtectorTemplate($html, 'sizer'), $sizer);
        preg_match('/<div class="([^"]*)" data-places data-boxes><\/div>/', finProtectorTemplate($html, 'row'), $places);
        preg_match('/^\s*<div class="([^"]*)">/', finProtectorTemplate($html, 'box'), $box);
        preg_match('/^\s*<div class="([^"]*)" data-fin-protector-row><\/div>\s*$/', finProtectorTemplate($html, 'custom'), $custom);

        $line = finProtectorClassWords($places[1] ?? '');

        expect($sizer)->not->toBe([], $page)
            // An invisible box holds its place's width and gives it no height: a place with no box of the row is a line's width and nothing more.
            ->and(finProtectorClassWords($sizer[1] ?? ''))->toContain('invisible', 'col-start-1', 'row-start-1', 'h-0')
            // The places stand side by side with a gap between them, and with none between their lines.
            ->and($line)->toContain('flex', 'flex-wrap', 'items-start', 'gap-x-4', $pull)
            ->and(array_values(preg_grep('/^gap-(?:y-)?[\d.]+$/', $line)))->toBe([], $page)
            // The space between the lines stands above each box, in its place or after the places.
            ->and(finProtectorClassWords($box[1] ?? ''))->toContain('col-start-1', 'row-start-1', 'grid', $space)
            // A custom permission's box has the same space above it, pulled back too, so its row keeps its height.
            ->and(finProtectorClassWords($custom[1] ?? ''))->toContain('col-span-full', $pull);
    }
})->with(['Filament\'s spacing' => false, 'compact' => true]);

it('keeps in the list a template of its own for a custom permission, spanning the grid, and none for a row of one box: pages and widgets are rows', function (): void {
    config(['fin-protector.editor.layout' => 'list']);

    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match('/^\s*<div class="([^"]*)" data-fin-protector-row><\/div>\s*$/', finProtectorTemplate($html, 'custom'), $custom);

    expect($custom)->not->toBe([])
        ->and(finProtectorClassWords($custom[1] ?? ''))->toContain('col-span-full', 'flex', 'flex-wrap')
        ->and($html)->not->toContain('<template x-ref="single">')
        ->and($html)->not->toContain('data-singles');
});

it('draws each group of the cards as a grid of cards out of Alpine\'s reach, as many a line as fit at 19rem each', function (): void {
    config(['fin-protector.editor.layout' => 'cards']);

    preg_match('/^\s*<div class="([^"]*)" x-ignore><\/div>\s*$/', finProtectorTemplate(Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html(), 'rows'), $grid);

    expect($grid)->not->toBe([])
        ->and(finProtectorClassWords($grid[1] ?? ''))->toContain('grid', 'grid-cols-[repeat(auto-fill,minmax(19rem,1fr))]', 'items-start');
});

it('draws a row of the cards as a card in the look of Filament\'s section: its checkbox, name, badges and notes in its head, its boxes two a line under it, then the lines under the row', function (): void {
    config(['fin-protector.editor.layout' => 'cards']);

    $edit = finProtectorTemplate(Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html(), 'row');
    $view = finProtectorTemplate(finProtectorDrawnTree($this->role, TreeLayout::Cards, false, true), 'row');

    foreach (['edit' => $edit, 'view' => $view] as $page => $row) {
        preg_match('/^\s*<div role="group" class="([^"]*)" data-fin-protector-row>\s*<div class="([^"]*)">(.*?)<\/div>\s*<div class="([^"]*)" data-boxes><\/div>\s*<div class="[^"]*" data-under><\/div>\s*<\/div>\s*$/s', $row, $parts);

        $head = $parts[3] ?? '';

        expect($parts)->not->toBe([], $page)
            ->and(finProtectorClassWords($parts[1] ?? ''))->toContain('rounded-xl', 'bg-white', 'shadow-sm', 'ring-1', 'ring-gray-950/5', 'dark:bg-gray-900', 'dark:ring-white/10')
            ->and(finProtectorClassWords($parts[2] ?? ''))->toContain('flex', 'border-b')
            ->and($head)->toContain('data-label', 'data-notes')
            ->and(strpos($head, 'data-label'))->toBeLessThan((int) strpos($head, 'data-notes'))
            // Two boxes a line, each column as wide as its widest label, narrower where the card is.
            ->and(finProtectorClassWords($parts[4] ?? ''))->toContain('grid', 'grid-cols-[repeat(2,minmax(0,max-content))]');
    }

    expect($edit)->toContain('data-check')
        ->and(strpos($edit, 'data-check'))->toBeLessThan((int) strpos($edit, 'data-label'))
        ->and($view)->not->toContain('data-check');
});

it('draws a page or a widget of one box, and a custom permission, as a small card, the box in front of the name, on the edit page and with the icons on the view page', function (): void {
    config(['fin-protector.editor.layout' => 'cards']);

    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();
    $edit = finProtectorTemplate($html, 'single');
    $view = finProtectorTemplate(finProtectorDrawnTree($this->role, TreeLayout::Cards, false, true), 'single');
    $card = ['rounded-xl', 'bg-white', 'shadow-sm', 'ring-1', 'ring-gray-950/5', 'dark:bg-gray-900', 'dark:ring-white/10'];

    preg_match('/^\s*<div role="group" class="([^"]*)" data-fin-protector-row>/', $edit, $single);
    preg_match('/<span\b[^>]*data-boxes>(.*?)<\/span>\s*<div\b[^>]*data-label>/s', $edit, $box);
    preg_match('/^\s*<div class="([^"]*)" data-fin-protector-row><\/div>\s*$/', finProtectorTemplate($html, 'custom'), $custom);

    expect($single)->not->toBe([])
        ->and(finProtectorClassWords($single[1] ?? ''))->toContain(...$card)
        ->and($edit)->toContain('data-notes')
        ->and($edit)->not->toContain('data-check')
        // The box comes first, its label read aloud only, then the name.
        ->and($box[1] ?? '')->toMatch('/^\s*<label\b[^>]*>.*?type="checkbox".*?<span class="fi-sr-only" data-text><\/span>\s*<\/label>\s*$/s')
        ->and($view)->not->toContain('type="checkbox"')
        ->and($view)->toContain('data-held hidden', 'data-not-held hidden', '<span class="fi-sr-only" data-text></span>')
        ->and(strpos($view, 'data-boxes'))->toBeLessThan((int) strpos($view, 'data-label'))
        ->and($custom)->not->toBe([])
        ->and(finProtectorClassWords($custom[1] ?? ''))->toContain(...$card);
});

it('gives each resource row every place of its group where the page has places, made once for the group with an invisible box for each label its rows give that ability, puts a box of Filament\'s twelve in its place and the row\'s other boxes after the places, leaves out the empty places after the row\'s last box, puts the lines under a row in its line under the boxes, and puts a row of one box after the other rows of its source in the group where it has no strip', function (): void {
    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');

    preg_match('/\n        draw\(container, group, isOpen\) \{(.*?)\n        \},\n/s', $script, $draw);

    $draw = $draw[1] ?? '';

    expect($draw)->toContain(
        // The group's places, once per draw of the group, where the page has a template for them: one per column of the group, in its order.
        'const places = templates.place === undefined ? [] : group.columns.map((place) => {',
        "const slot = clone('place')",
        // An invisible box for each label the group's rows give that ability, whether a search shows the row or not, so a place keeps its width.
        'new Set(group.rows.flatMap((row) => row.boxes.filter((box, boxIndex) => row.places?.[boxIndex] === place).map((box) => box[1])))',
        "const sizer = clone('sizer')",
        'sizer.lastElementChild.textContent = tree.labels[label]',
        // Copied into a resource row whose template has room for them, before its boxes go in.
        "const placesOfRow = element.querySelector('[data-places]')",
        'if (placesOfRow !== null && row.places !== undefined) {',
        'placesOfRow.append(...places.map((slot) => slot.cloneNode(true)))',
        // A box's place is read from the row the tree sends: a place the row has no slot for, or none, is no slot, and the box goes after the places.
        'const slot = element.querySelector(`[data-place="${row.places?.[boxIndex] ?? -1}"]`)',
        'slot.append(cell)',
        'boxes.append(cell)',
        // The places after the row's last box that hold none of its boxes are left out.
        "const slots = [...element.querySelectorAll('[data-place]')]",
        "while (slots.length && slots.at(-1).querySelector(':scope > :not([data-sizer])') === null) {",
        'slots.pop().remove()',
        'below.append(...under)',
        'below.remove()',
        'const after = document.createDocumentFragment()',
        'const into = isCustom || isSingle ? (singles ?? after) : (table ?? rows)',
        'rows.append(after)',
    )
        // A place carries the number of its ability, as a whole line, so a box finds its own place and no other.
        ->and($draw)->toMatch('/^ *slot\.dataset\.place = place$/m')
        // A row's places are in it before its boxes go in, and the empty ones at its end are left out after the last box went in.
        ->and(strpos($draw, 'placesOfRow.append('))->toBeLessThan((int) strpos($draw, 'row.boxes.forEach((box, boxIndex) => {'))
        ->and(strpos($draw, 'slots.pop().remove()'))->toBeGreaterThan((int) strpos($draw, 'slot.append(cell)'))
        // No fixed lines of places.
        ->and($draw)->not->toContain('[data-line]')
        // The rows of one box go in when the next source's rows begin, and the last of them after every row: before the tooltips start.
        ->and(substr_count($draw, 'rows.append(after)'))->toBe(2)
        ->and(strrpos($draw, 'rows.append(after)'))->toBeLessThan((int) strpos($draw, "rows.querySelectorAll('[data-fin-protector-tip]')"))
        ->and(strpos($draw, 'into.append(element)'))->toBeLessThan((int) strrpos($draw, 'rows.append(after)'));
});

it('writes Filament\'s spacing where compact is off and the tighter one where it is on, in the list and on the cards, each set whole in the layout\'s view, and nothing but the spacing differs', function (string $layout, array $parts): void {
    $file = dirname(__DIR__, 3).'/resources/views/partials/layouts/'.$layout.'.blade.php';
    $view = is_file($file) ? (string) file_get_contents($file) : '';

    config(['fin-protector.editor.layout' => $layout]);

    $off = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    config(['fin-protector.editor.compact' => true]);

    $on = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    foreach ($parts as $part => [$template, $pattern, $filament, $compact]) {
        $classesOf = fn (string $html): string => preg_match($pattern, finProtectorTemplate($html, $template), $class) === 1 ? $class[1] : '';
        $offClasses = finProtectorClassWords($classesOf($off));
        $onClasses = finProtectorClassWords($classesOf($on));
        $differ = [...array_diff($offClasses, $onClasses), ...array_diff($onClasses, $offClasses)];

        expect($offClasses)->not->toBe([], $part)
            ->and($offClasses)->toContain(...finProtectorClassWords($filament))
            ->and($onClasses)->toContain(...finProtectorClassWords($compact))
            ->and(array_intersect($offClasses, array_diff(finProtectorClassWords($compact), finProtectorClassWords($filament))))->toBe([], $part)
            ->and(array_intersect($onClasses, array_diff(finProtectorClassWords($filament), finProtectorClassWords($compact))))->toBe([], $part)
            // Both sets written whole, as one string each, so the host's theme finds every class.
            ->and($view)->toContain("\$compact ? '".$compact."' : '".$filament."'");

        // Spacing only: no text size, color, border or width differs. A margin may be pulled back.
        foreach ($differ as $class) {
            expect($class)->toMatch('/^-?(?:[pm][xytrblse]?|gap(?:-[xy])?)-/', $part.': '.$class);
        }
    }
})->with([
    'the list' => ['list', [
        'a group\'s rows' => ['rows', '/<div class="([^"]*)" x-ignore>/', 'p-6', 'px-3 py-3'],
        'the gaps between the rows' => ['rows', '/<div class="([^"]*)" x-ignore>/', 'gap-x-4 gap-y-8', 'gap-x-4 gap-y-4'],
        'the lines of a row' => ['row', '/<div class="([^"]*)">\s*<div class="[^"]*" data-places data-boxes>/', 'gap-4', 'gap-y-1'],
        // The space between a row's lines of boxes stands above each box, and is pulled back over the first line: no row gap, so a line of only empty places adds nothing.
        'the line of a row\'s boxes' => ['row', '/<div class="([^"]*)" data-places data-boxes>/', '-mt-4', '-mt-1'],
        'the space above a box' => ['box', '/^\s*<div class="([^"]*)">/', 'mt-4', 'mt-1'],
        'a custom permission' => ['custom', '/^\s*<div class="([^"]*)" data-fin-protector-row>/', '-mt-4', '-mt-1'],
    ]],
    'the cards' => ['cards', [
        'a group\'s rows' => ['rows', '/<div class="([^"]*)" x-ignore>/', 'p-6', 'px-3 py-3'],
        'the gaps between the cards' => ['rows', '/<div class="([^"]*)" x-ignore>/', 'gap-6', 'gap-4'],
        'a card\'s head' => ['row', '/<div class="([^"]*)">\s*<span class="[^"]*" data-check>/', 'px-6 py-4', 'px-4 py-3'],
        'a card\'s boxes' => ['row', '/<div class="([^"]*)" data-boxes>/', 'p-6', 'px-4 py-3'],
        'the gaps between a card\'s boxes' => ['row', '/<div class="([^"]*)" data-boxes>/', 'gap-4', 'gap-x-6 gap-y-1.5'],
        'the lines under a card\'s row' => ['row', '/<div class="([^"]*)" data-under>/', 'px-6 pb-6', 'px-4 pb-3'],
        'a small card of one box' => ['single', '/^\s*<div role="group" class="([^"]*)" data-fin-protector-row>/', 'px-6 py-4', 'px-4 py-3'],
        'a small card of a custom permission' => ['custom', '/^\s*<div class="([^"]*)" data-fin-protector-row>/', 'px-6 py-4', 'px-4 py-3'],
    ]],
]);

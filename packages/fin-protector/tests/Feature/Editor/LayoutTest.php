<?php

declare(strict_types=1);

use Acme\Audit\Resources\Entries\EntryResource;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Forms\Components\PermissionsField;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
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
        'key' => 'one',
    ])->render();

    preg_match('/<h3 class="([^"]*)" x-text="section.label"/', $one, $heading);

    expect($one)->not->toContain('data-fin-protector-tab')
        ->and($heading[1] ?? '')->toContain('font-semibold')
        ->and($heading[1] ?? '')->not->toContain('fi-sr-only');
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

it('names each filter in the package\'s words and reads Filament\'s own word for all while nothing in it is ticked', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    expect(__('filament-tables::table.filters.multi_select.placeholder'))->toBe('All')
        ->and(__('fin-protector::editor.filters.type'))->toBe('Type')
        ->and(__('fin-protector::editor.filters.package'))->toBe('Package')
        ->and(substr_count($html, 'data-fin-protector-filter="types"'))->toBe(1)
        ->and(substr_count($html, 'data-fin-protector-filter="packages"'))->toBe(1)
        ->and(substr_count($html, ", types) ?? 'All'\">All</span>"))->toBe(1)
        ->and(substr_count($html, ", packages) ?? 'All'\">All</span>"))->toBe(1)
        ->and($html)->toMatch('/>\s*Type\s*</')
        ->and($html)->toMatch('/>\s*Package\s*</');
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

it('keeps the width of every count: what it reads and its two widest forms stand in one cell, those two invisible and not read, with figures of one width', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match_all(
        "/<span class=\"([^\"]*)\" data-fin-protector-count-width>\\s*<span x-text=\"count\\(([^\"]*)\\)\" class=\"col-start-1 row-start-1\" data-fin-protector-count=\"(\\w+)\"><\\/span>\\s*<span x-text=\"widest\\('plain'\\)\" class=\"invisible col-start-1 row-start-1\" aria-hidden=\"true\"><\\/span>\\s*<span x-text=\"widest\\('shown'\\)\" class=\"invisible col-start-1 row-start-1\" aria-hidden=\"true\"><\\/span>\\s*<\\/span>/",
        $html,
        $cells,
        PREG_SET_ORDER,
    );

    // The role's count, a section's and a group's, each written once: Alpine repeats the last two per tab and per group.
    expect(substr_count($html, 'data-fin-protector-count='))->toBe(3)
        ->and(array_column($cells, 3))->toBe(['all', 'section', 'group'])
        ->and(array_column($cells, 2))->toBe(['scopes.all', 'scopes.sections[sectionIndex]', 'scopes.groups[group.id]'])
        ->and(array_map(fn (string $classes): array => array_values(array_intersect(explode(' ', $classes), ['inline-grid', 'tabular-nums'])), array_column($cells, 1)))->toBe(array_fill(0, 3, ['inline-grid', 'tabular-nums']));
});

it('keeps the page\'s scrollbar in its place while the tree is in the page, so a tab or a filter that makes the page shorter than the window moves nothing sideways', function (): void {
    $view = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/partials/permission-tree.blade.php');
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match('/<div class="(fin-protector-permissions\b[^"]*)">/', $html, $root);

    expect(explode(' ', $root[1] ?? ''))->toContain('[html:has(&)]:[scrollbar-gutter:stable]')
        ->and(substr_count($view, 'scrollbar-gutter'))->toBe(1);
});

it('gives a row a checkbox of its own in front of its name, named by Filament\'s "Select all" and the row\'s name', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match('/<template x-ref="bulk">(.*?)<\/template>/s', $html, $bulk);
    preg_match('/<template x-ref="row">(.*?)<\/template>/s', $html, $row);

    expect($bulk[1] ?? '')->toContain('data-fin-protector-bulk="row"')
        ->and($bulk[1] ?? '')->toContain('type="checkbox"')
        ->and($bulk[1] ?? '')->toContain('<span class="fi-sr-only" data-select>Select all</span>')
        ->and($bulk[1] ?? '')->not->toContain('Deselect all')
        ->and($row[1] ?? '')->toContain('data-check')
        ->and(strpos($row[1] ?? '', 'data-check'))->toBeLessThan((int) strpos($row[1] ?? '', 'data-label'));
});

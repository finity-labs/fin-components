<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.com']));
    $this->role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
});

it('draws the matrix where nothing is set and the list where the config sets it, each from its own partial', function (): void {
    $drawn = new ArrayObject;

    View::composer('fin-protector::partials.layouts.*', function (Illuminate\View\View $view) use ($drawn): void {
        $drawn[] = $view->name();
    });

    $matrix = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();
    $byDefault = array_values(array_unique($drawn->getArrayCopy()));

    $drawn->exchangeArray([]);
    config(['fin-protector.editor.layout' => 'list']);

    $list = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    expect($byDefault)->toBe(['fin-protector::partials.layouts.matrix'])
        ->and(array_values(array_unique($drawn->getArrayCopy())))->toBe(['fin-protector::partials.layouts.list'])
        ->and($matrix)->toContain('data-cells')
        ->and($list)->not->toContain('data-cells');
});

it('draws each group of the matrix as a table in a frame that scrolls sideways, with a row for its headings, and a strip below it for the rows drawn as one box', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();
    $rows = finProtectorTemplate($html, 'rows');

    preg_match('/^\s*<div x-ignore>\s*<div class="([^"]*)" data-table>\s*<table\b[^>]*>\s*<thead>\s*<tr data-heads>(.*?)<\/tr>\s*<\/thead>\s*<\/table>\s*<\/div>\s*<div class="[^"]*" data-singles><\/div>\s*<\/div>\s*$/s', $rows, $parts);

    expect($parts)->not->toBe([])
        ->and(finProtectorClassWords($parts[1] ?? ''))->toContain('overflow-x-auto')
        // A heading over the names, read aloud only, and an empty cell over the boxes after the columns. The script puts the columns' headings between them.
        ->and($parts[2] ?? '')->toMatch('/^\s*<th scope="col" class="[^"]*"><span class="fi-sr-only">'.preg_quote(e(__('fin-protector::roles.form.name')), '/').'<\/span><\/th>\s*<td class="[^"]*"><\/td>\s*$/');
});

it('heads a column of the matrix with a heading cell for a column, which the script writes the column\'s word in', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match('/^\s*<th scope="col" class="([^"]*)"><\/th>\s*$/', finProtectorTemplate($html, 'head'), $head);

    expect($head)->not->toBe([])
        ->and(finProtectorClassWords($head[1] ?? ''))->toContain('text-center', 'align-bottom', 'text-xs', 'font-medium', 'text-gray-500');
});

it('draws a row of the matrix as a group of the table: its name cell with the row\'s checkbox before the name, then the cell its other boxes go in after the columns', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();
    $row = finProtectorTemplate($html, 'row');

    preg_match('/^\s*<tbody\b([^>]*)>\s*<tr\b([^>]*)>(.*)<\/tr>\s*<\/tbody>\s*$/s', $row, $parts);
    preg_match_all('/<td\b[^>]*>(.*?)<\/td>/s', $parts[3] ?? '', $cells);

    $name = $cells[1][0] ?? '';

    expect($parts)->not->toBe([])
        ->and($parts[1] ?? '')->toContain('role="group"', 'data-fin-protector-row')
        ->and($parts[2] ?? '')->toContain('data-cells')
        // The name cell and the last cell: the script puts the columns' cells between them.
        ->and($cells[1])->toHaveCount(2)
        ->and($name)->toContain('data-check', 'data-label', 'data-notes')
        ->and(strpos($name, 'data-check'))->toBeLessThan((int) strpos($name, 'data-label'))
        ->and(strpos($name, 'data-label'))->toBeLessThan((int) strpos($name, 'data-notes'))
        ->and($cells[1][1] ?? '')->toContain('data-boxes')
        ->and($cells[1][1] ?? '')->not->toContain('data-label');
});

it('draws a box in a column centred in its cell, its checkbox in its label, and its label read aloud only, on the edit page and with the icons on the view page', function (): void {
    $edit = finProtectorTemplate(Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html(), 'cell');
    $view = finProtectorTemplate(finProtectorDrawnTree($this->role, TreeLayout::Matrix, false, true), 'cell');

    preg_match('/^\s*<td class="[^"]*">\s*<div class="([^"]*)">\s*<label\b[^>]*>(.*?)<\/label>\s*<\/div>\s*<\/td>\s*$/s', $edit, $parts);

    expect($parts)->not->toBe([])
        ->and(finProtectorClassWords($parts[1] ?? ''))->toContain('flex', 'justify-center')
        ->and($parts[2] ?? '')->toContain('type="checkbox"')
        ->and($parts[2] ?? '')->toMatch('/<span class="fi-sr-only" data-text><\/span>\s*$/')
        ->and($view)->toMatch('/^\s*<td class="[^"]*">/')
        ->and($view)->not->toContain('type="checkbox"')
        ->and($view)->toContain('data-held hidden', 'data-not-held hidden', '<span class="fi-sr-only" data-text></span>');
});

it('carries an empty cell for a column a row has no box in, and a row of one cell for the lines under a row, whose span the script sets', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();
    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');

    expect(finProtectorTemplate($html, 'gap'))->toMatch('/^\s*<td><\/td>\s*$/')
        ->and(finProtectorTemplate($html, 'detail-row'))->toMatch('/^\s*<tr>\s*<td class="[^"]*"><\/td>\s*<\/tr>\s*$/')
        // The name cell, a cell per column and the last cell: a property of the cell, and no class. Pinned on the line of this row's own cell, as a package's heading in the table spans the same cells in a line of its own.
        ->and($script)->toContain('lines.firstElementChild.colSpan = 2 + group.columns.length');
});

it('draws a page or a widget of one box as that box in front of its name, its label read aloud only, on the edit page and with the icons on the view page', function (): void {
    $edit = finProtectorTemplate(Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html(), 'single');
    $view = finProtectorTemplate(finProtectorDrawnTree($this->role, TreeLayout::Matrix, false, true), 'single');

    preg_match('/<span\b[^>]*data-boxes>(.*?)<\/span>\s*<div\b[^>]*data-label>/s', $edit, $box);

    expect($edit)->toMatch('/^\s*<div\b[^>]*\brole="group"[^>]*>/')
        ->and($edit)->toContain('data-fin-protector-row', 'data-notes')
        ->and($edit)->not->toContain('data-check')
        // The box comes first, then the name.
        ->and($box[1] ?? '')->toMatch('/^\s*<label\b[^>]*>.*?type="checkbox".*?<span class="fi-sr-only" data-text><\/span>\s*<\/label>\s*$/s')
        ->and($view)->not->toContain('type="checkbox"')
        ->and($view)->toContain('data-held hidden', 'data-not-held hidden', '<span class="fi-sr-only" data-text></span>')
        ->and(strpos($view, 'data-boxes'))->toBeLessThan((int) strpos($view, 'data-label'));
});

it('places each box by what the cloned templates hold, from the places, columns and heads the tree sends, and is told no layout\'s name', function (): void {
    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');
    // A comment can use any word.
    $code = (string) preg_replace('/^\s*\/\/.*$/m', '', $script);

    preg_match('/\n        draw\(container, group, isOpen\) \{(.*?)\n        \},\n/s', $script, $draw);

    $draw = $draw[1] ?? '';

    expect($draw)->toContain(
        'row.places',
        // A heading per column, and a cell per column, the box of that place or an empty one.
        "heads.lastElementChild.before(\n                    ...group.columns.map((place) => {\n                        const head = clone('head')\n\n                        head.textContent = tree.labels[tree.heads[place]]\n",
        "cells.lastElementChild.before(...group.columns.map((place) => placed.get(place) ?? clone('gap')))",
        "querySelector('[data-heads]')",
        "querySelector('[data-cells]')",
        "querySelector('[data-singles]')",
        "clone('head')",
        "clone('cell')",
        "clone('gap')",
        "clone('single')",
        "clone('detail-row')",
        // A box goes into a column only where the group has that column.
        'group.columns.includes(row.places?.[boxIndex])',
        // The class of a twin and the policy's detail go into a row of their own under a row with cells, where the page has a template for it, or into the row's own line under its boxes, where it has one.
        "const below = element.querySelector('[data-under]')",
        "const under = (cells !== null && templates['detail-row'] !== undefined) || below !== null ? [] : notes",
        "under.push(note('source', row.class, `\${id}-class`))",
        "under.push(note('detail', line, `\${id}-detail-\${place}`))",
        'cells.after(lines)',
    )
        // One helper fills a box, wherever it stands, and hands a refused box's reason to the row's lines where the row has them.
        ->and($script)->toContain("\n        fill(element, box, rowId, boxIndex, lines = null) {\n")
        ->and(substr_count($draw, 'this.fill('))->toBeGreaterThanOrEqual(2);

    foreach (TreeLayout::cases() as $layout) {
        foreach (["'", '"', '`'] as $quote) {
            expect($code)->not->toContain($quote.$layout->value.$quote);
        }
    }
});

it('writes Filament\'s spacing where compact is off, the default, and the tighter one where it is on, each set whole in the view, and nothing but the spacing differs', function (): void {
    $partials = dirname(__DIR__, 3).'/resources/views/partials';
    $views = (string) file_get_contents($partials.'/permission-tree.blade.php').(is_file($partials.'/layouts/matrix.blade.php') ? (string) file_get_contents($partials.'/layouts/matrix.blade.php') : '');

    expect(config('fin-protector.editor.compact'))->toBeFalse();

    $off = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    config(['fin-protector.editor.compact' => true]);

    $on = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    // Each part, how to find its classes, and its spacing: Filament's, then the tighter one.
    $parts = [
        'tree' => [fn (string $html): string => preg_match('/<div\b[^>]*data-fin-protector-tree[^>]*>/s', $html, $tag) === 1 && preg_match('/\bclass="([^"]*)"/', $tag[0], $class) === 1 ? $class[1] : '', 'gap-y-6', 'gap-y-4'],
        'toolbar' => [fn (string $html): string => preg_match('/<div class="([^"]*)" data-fin-protector-toolbar>/', $html, $class) === 1 ? $class[1] : '', 'gap-4', 'gap-x-4 gap-y-2'],
        'heading over the names' => [fn (string $html): string => preg_match('/<th scope="col" class="([^"]*)"><span class="fi-sr-only">/', finProtectorTemplate($html, 'rows'), $class) === 1 ? $class[1] : '', 'px-3 py-3.5', 'px-3 py-2'],
        'heading of a column' => [fn (string $html): string => preg_match('/<th scope="col" class="([^"]*)">/', finProtectorTemplate($html, 'head'), $class) === 1 ? $class[1] : '', 'px-3 py-3.5', 'px-1 py-2'],
        'name cell' => [fn (string $html): string => preg_match_all('/<td class="([^"]*)">/', finProtectorTemplate($html, 'row'), $class) >= 1 ? $class[1][0] : '', 'px-3 py-3.5', 'px-3 py-2'],
        'cell of a column' => [fn (string $html): string => preg_match('/<td class="([^"]*)">/', finProtectorTemplate($html, 'cell'), $class) === 1 ? $class[1] : '', 'px-3 py-4', 'px-1 py-2'],
        'last cell' => [fn (string $html): string => preg_match_all('/<td class="([^"]*)">/', finProtectorTemplate($html, 'row'), $class) === 2 ? $class[1][1] : '', 'px-3 py-3.5', 'px-3 py-2'],
        'boxes after the columns' => [fn (string $html): string => preg_match('/<div class="([^"]*)" data-boxes>/', finProtectorTemplate($html, 'row'), $class) === 1 ? $class[1] : '', 'gap-4', 'gap-x-4 gap-y-1'],
        'lines under a row' => [fn (string $html): string => preg_match('/<td class="([^"]*)">/', finProtectorTemplate($html, 'detail-row'), $class) === 1 ? $class[1] : '', 'pb-4', 'pb-2'],
        'a group\'s rows of one box' => [fn (string $html): string => preg_match('/<div class="([^"]*)" data-singles>/', finProtectorTemplate($html, 'rows'), $class) === 1 ? $class[1] : '', 'px-3 py-4', 'px-3 py-3'],
    ];

    foreach ($parts as $part => [$classesOf, $filament, $compact]) {
        $offClasses = finProtectorClassWords($classesOf($off));
        $onClasses = finProtectorClassWords($classesOf($on));
        $differ = [...array_diff($offClasses, $onClasses), ...array_diff($onClasses, $offClasses)];

        expect($offClasses)->not->toBe([], $part)
            ->and($offClasses)->toContain(...finProtectorClassWords($filament))
            ->and($onClasses)->toContain(...finProtectorClassWords($compact))
            ->and(array_intersect($offClasses, array_diff(finProtectorClassWords($compact), finProtectorClassWords($filament))))->toBe([], $part)
            ->and(array_intersect($onClasses, array_diff(finProtectorClassWords($filament), finProtectorClassWords($compact))))->toBe([], $part)
            // Both sets written whole, as one string each, so the host's theme finds every class.
            ->and($views)->toContain("\$compact ? '".$compact."' : '".$filament."'");

        // Spacing only: no text size, color, border or width differs.
        foreach ($differ as $class) {
            expect($class)->toMatch('/^(?:[pm][xytrblse]?|gap(?:-[xy])?)-/', $part.': '.$class);
        }
    }
});

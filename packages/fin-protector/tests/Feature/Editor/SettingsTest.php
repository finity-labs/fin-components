<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Infolists\Components\Entry;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Forms\Components\PermissionsField;
use FinityLabs\FinProtector\Infolists\Components\PermissionsEntry;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\CreateRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.com']));
    $this->role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->role->givePermissionTo(Permission::findOrCreate('thing.view', 'web'));
});

/**
 * The permissions field of the role form's edit page, on the roles panel,
 * which carries no plugin.
 */
function finProtectorSettingsField(Role $role): PermissionsField
{
    $field = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])->instance()->form->getFlatFields()['permissions'];

    expect($field)->toBeInstanceOf(PermissionsField::class);

    return $field;
}

/**
 * The permissions entry of a view page's infolist.
 */
function finProtectorSettingsEntry(Testable $page): PermissionsEntry
{
    foreach ($page->instance()->getSchema('infolist')->getFlatComponents(withHidden: true) as $component) {
        if ($component instanceof Entry && $component->getName() === 'permissions') {
            expect($component)->toBeInstanceOf(PermissionsEntry::class);

            return $component;
        }
    }

    throw new RuntimeException('The view page has no permissions entry.');
}

/**
 * Opens the package's own View page of the role, on the admin panel, which
 * carries the plugin.
 */
function finProtectorSettingsViewPage(Role $role): Testable
{
    Gate::policy(Role::class, OpenRolePolicy::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return Livewire::test(ViewRole::class, ['record' => $role->getKey()])->assertOk();
}

/**
 * Each layout and spacing the tree's partial is handed, in the order it is
 * drawn.
 */
function finProtectorPartialSettings(): ArrayObject
{
    $seen = new ArrayObject;

    View::composer('fin-protector::partials.permission-tree', function (Illuminate\View\View $view) use ($seen): void {
        $data = $view->getData();
        $seen[] = ['layout' => $data['layout'] ?? null, 'compact' => $data['compact'] ?? null];
    });

    return $seen;
}

it('ships the matrix and Filament\'s spacing, and a field with nothing set draws the matrix with Filament\'s spacing', function (): void {
    $shipped = require dirname(__DIR__, 3).'/config/fin-protector.php';

    expect($shipped['editor'])->toBe(['layout' => 'matrix', 'compact' => false])
        ->and(config('fin-protector.editor'))->toBe(['layout' => 'matrix', 'compact' => false]);

    $field = finProtectorSettingsField($this->role);

    expect(FinProtectorPlugin::on())->toBeNull()
        ->and($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and($field->isCompactTree())->toBeFalse();

    // The admin panel carries the plugin, with neither option set.
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(FinProtectorPlugin::on())->not->toBeNull()
        ->and(FinProtectorPlugin::on()->getEditorLayout())->toBeNull()
        ->and(FinProtectorPlugin::on()->isCompactEditor())->toBeNull()
        ->and($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and($field->isCompactTree())->toBeFalse();
});

it('reads the layout and the spacing from the config on a panel without the plugin, and on a panel whose plugin sets neither', function (): void {
    config(['fin-protector.editor.layout' => 'list', 'fin-protector.editor.compact' => true]);

    $field = finProtectorSettingsField($this->role);

    foreach (['roles', 'staff', 'admin'] as $panel) {
        Filament::setCurrentPanel(Filament::getPanel($panel));

        expect($field->getTreeLayout())->toBe(TreeLayout::List, $panel)
            ->and($field->isCompactTree())->toBeTrue($panel);
    }

    Filament::setCurrentPanel(Filament::getPanel('staff'));

    expect(FinProtectorPlugin::on())->toBeNull();
});

it('lets the plugin of the panel the screen is in win over the config on that panel, while a panel without the plugin keeps the config', function (): void {
    config(['fin-protector.editor.layout' => 'matrix', 'fin-protector.editor.compact' => false]);

    $field = finProtectorSettingsField($this->role);
    $plugin = FinProtectorPlugin::on(Filament::getPanel('admin'));

    expect($plugin->editorLayout(TreeLayout::List))->toBe($plugin)
        ->and($plugin->compactEditor())->toBe($plugin)
        ->and($plugin->getEditorLayout())->toBe(TreeLayout::List)
        ->and($plugin->isCompactEditor())->toBeTrue();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    expect($field->getTreeLayout())->toBe(TreeLayout::List)
        ->and($field->isCompactTree())->toBeTrue();

    Filament::setCurrentPanel(Filament::getPanel('staff'));
    expect($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and($field->isCompactTree())->toBeFalse();

    // The other way round: the plugin's matrix and its "not compact" win over the config's list and compact.
    config(['fin-protector.editor.layout' => 'list', 'fin-protector.editor.compact' => true]);
    $plugin->editorLayout(TreeLayout::Matrix)->compactEditor(false);

    expect($plugin->isCompactEditor())->toBeFalse();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    expect($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and($field->isCompactTree())->toBeFalse();

    Filament::setCurrentPanel(Filament::getPanel('staff'));
    expect($field->getTreeLayout())->toBe(TreeLayout::List)
        ->and($field->isCompactTree())->toBeTrue();

    // A closure is asked each time.
    $layout = TreeLayout::List;
    $compact = true;
    $plugin->editorLayout(function () use (&$layout): TreeLayout|string {
        return $layout;
    })->compactEditor(function () use (&$compact): bool {
        return $compact;
    });
    config(['fin-protector.editor.layout' => 'matrix', 'fin-protector.editor.compact' => false]);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    expect($field->getTreeLayout())->toBe(TreeLayout::List)
        ->and($field->isCompactTree())->toBeTrue();

    $layout = 'list';
    $compact = false;
    expect($plugin->getEditorLayout())->toBe(TreeLayout::List)
        ->and($field->getTreeLayout())->toBe(TreeLayout::List)
        ->and($field->isCompactTree())->toBeFalse();

    $layout = TreeLayout::Matrix;
    config(['fin-protector.editor.layout' => 'list']);
    expect($field->getTreeLayout())->toBe(TreeLayout::Matrix);

    // The layout as a string.
    $plugin->editorLayout('list');
    config(['fin-protector.editor.layout' => 'matrix']);

    expect($plugin->getEditorLayout())->toBe(TreeLayout::List)
        ->and($field->getTreeLayout())->toBe(TreeLayout::List);

    // A layout the plugin does not know, or none, leaves it to the config.
    $plugin->editorLayout('grid');
    config(['fin-protector.editor.layout' => 'list']);

    expect($plugin->getEditorLayout())->toBeNull()
        ->and($field->getTreeLayout())->toBe(TreeLayout::List);

    $plugin->editorLayout(null);

    expect($plugin->getEditorLayout())->toBeNull()
        ->and($field->getTreeLayout())->toBe(TreeLayout::List);
});

it('draws the matrix and reports a finding for a layout it does not know', function (mixed $layout): void {
    config(['fin-protector.editor.layout' => $layout]);

    $field = finProtectorSettingsField($this->role);

    expect($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and(finProtectorRegistryFindings('editor.layout'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'editor.layout', 'expected' => 'matrix, list, cards or a TreeLayout case'], null],
        ]);

    // The page is drawn, with the matrix handed to the tree.
    $seen = finProtectorPartialSettings();
    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->assertOk();

    expect($seen->getArrayCopy())->toBe([['layout' => TreeLayout::Matrix, 'compact' => false]]);
})->with([
    'a word it does not know' => ['grid'],
    'an empty string' => [''],
    'cards in capitals' => ['CARDS'],
    'a known word in capitals' => ['LIST'],
    'a number' => [1],
    'a list' => [['list']],
]);

it('draws the matrix and reports nothing for a layout set to null, as a file that leaves it out', function (): void {
    config(['fin-protector.editor.layout' => null]);

    $field = finProtectorSettingsField($this->role);

    expect($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and(finProtectorRegistryFindings('editor.layout'))->toBe([])
        ->and(finProtectorRegistryFindings('editor'))->toBe([]);

    $seen = finProtectorPartialSettings();
    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->assertOk();

    expect($seen->getArrayCopy())->toBe([['layout' => TreeLayout::Matrix, 'compact' => false]]);
});

it('draws the layout the config names as a TreeLayout case, and reports nothing', function (TreeLayout $layout): void {
    config(['fin-protector.editor.layout' => $layout]);

    $field = finProtectorSettingsField($this->role);

    expect($field->getTreeLayout())->toBe($layout)
        ->and(finProtectorRegistryFindings('editor.layout'))->toBe([]);

    $seen = finProtectorPartialSettings();
    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->assertOk();

    expect($seen->getArrayCopy())->toBe([['layout' => $layout, 'compact' => false]]);
})->with([
    'the cards' => [TreeLayout::Cards],
    'the list' => [TreeLayout::List],
]);

it('draws the cards where the config or the plugin of the panel sets them, as a word or as the layout, and names the three layouts in the config\'s comment', function (): void {
    $file = (string) file_get_contents(dirname(__DIR__, 3).'/config/fin-protector.php');

    preg_match('/\|\s*Editor\s*\n(.*?)\'editor\' => \[/s', $file, $comment);

    expect(array_map(fn (TreeLayout $layout): string => $layout->value, TreeLayout::cases()))->toBe(['matrix', 'list', 'cards'])
        ->and($comment[1] ?? '')->toContain('matrix', 'list', 'cards');

    config(['fin-protector.editor.layout' => 'cards']);

    $field = finProtectorSettingsField($this->role);

    expect($field->getTreeLayout())->toBe(TreeLayout::Cards);

    // The page is drawn, with the cards handed to the tree.
    $seen = finProtectorPartialSettings();
    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->assertOk();

    expect($seen->getArrayCopy())->toBe([['layout' => TreeLayout::Cards, 'compact' => false]]);

    // The plugin's word, then the plugin's layout, over the config's matrix, on its own panel only.
    config(['fin-protector.editor.layout' => 'matrix']);
    $plugin = FinProtectorPlugin::on(Filament::getPanel('admin'));
    $plugin->editorLayout('cards');
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect($plugin->getEditorLayout())->toBe(TreeLayout::Cards)
        ->and($field->getTreeLayout())->toBe(TreeLayout::Cards);

    $plugin->editorLayout(TreeLayout::Cards);

    expect($plugin->getEditorLayout())->toBe(TreeLayout::Cards)
        ->and($field->getTreeLayout())->toBe(TreeLayout::Cards);

    Filament::setCurrentPanel(Filament::getPanel('staff'));

    expect($field->getTreeLayout())->toBe(TreeLayout::Matrix);
});

it('draws the matrix with Filament\'s spacing when the config has no editor settings, as a file published before them', function (): void {
    $field = finProtectorSettingsField($this->role);
    // The registry is read again each time, and reports nothing about the editor.
    $findings = function (): array {
        FinProtector::forget();

        return [finProtectorRegistryFindings('editor'), finProtectorRegistryFindings('editor.layout'), finProtectorRegistryFindings('editor.compact')];
    };

    config()->set('fin-protector.editor', null);

    expect($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and($field->isCompactTree())->toBeFalse()
        ->and($findings())->toBe([[], [], []]);

    config()->set('fin-protector.editor', []);

    expect($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and($field->isCompactTree())->toBeFalse()
        ->and($findings())->toBe([[], [], []]);

    config()->set('fin-protector', Arr::except(config('fin-protector'), ['editor']));

    expect(config()->has('fin-protector.editor'))->toBeFalse()
        ->and(config()->has('fin-protector.resolvers'))->toBeTrue()
        ->and($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and($field->isCompactTree())->toBeFalse()
        ->and($findings())->toBe([[], [], []]);

    // A panel whose plugin sets neither reads the same.
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and($field->isCompactTree())->toBeFalse();
});

it('uses the compact spacing for true only, and reports any other value but null', function (mixed $value, bool $compact, bool $reported): void {
    config(['fin-protector.editor.compact' => $value]);

    $field = finProtectorSettingsField($this->role);

    expect($field->isCompactTree())->toBe($compact)
        ->and(finProtectorRegistryFindings('editor.compact'))->toBe($reported ? [
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'editor.compact', 'expected' => 'true or false'], null],
        ] : []);

    // The plugin reads a closure's answer the same way.
    FinProtectorPlugin::on(Filament::getPanel('admin'))->compactEditor(fn (): mixed => $value);
    config(['fin-protector.editor.compact' => ! $compact]);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect($field->isCompactTree())->toBe($value === null ? ! $compact : $compact);
})->with([
    'true' => [true, true, false],
    'false' => [false, false, false],
    'null' => [null, false, false],
    'one, as an env file gives it' => ['1', false, true],
    'the number one' => [1, false, true],
    'zero' => [0, false, true],
    'zero as text' => ['0', false, true],
    'an empty string' => ['', false, true],
    'false as text' => ['false', false, true],
    'yes' => ['yes', false, true],
]);

it('leaves the spacing to the config when the plugin is handed null', function (): void {
    $field = finProtectorSettingsField($this->role);
    $plugin = FinProtectorPlugin::on(Filament::getPanel('admin'));
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    config(['fin-protector.editor.compact' => false]);
    $plugin->compactEditor(true);

    expect($field->isCompactTree())->toBeTrue();

    expect($plugin->compactEditor(null))->toBe($plugin)
        ->and($plugin->isCompactEditor())->toBeNull()
        ->and($field->isCompactTree())->toBeFalse();

    config(['fin-protector.editor.compact' => true]);

    expect($field->isCompactTree())->toBeTrue();
});

it('reports a layout the plugin is handed that names none, on its panel, and leaves the layout to the config; a closure is not asked', function (): void {
    config(['fin-protector.editor.layout' => 'list']);
    $plugin = FinProtectorPlugin::on(Filament::getPanel('admin'));
    $plugin->editorLayout('grid');

    $field = finProtectorSettingsField($this->role);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect($field->getTreeLayout())->toBe(TreeLayout::List)
        ->and(finProtectorRegistryFindings('grid'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'plugin', 'plugin' => 'fin-protector', 'field' => 'editorLayout', 'expected' => 'matrix, list, cards or a TreeLayout case'], 'admin'],
        ])
        ->and(finProtectorRegistryFindings('editor.layout'))->toBe([]);

    // A closure is asked when the tree is drawn, never when the registry is built.
    $asked = 0;
    $plugin->editorLayout(function () use (&$asked): string {
        $asked++;

        return 'grid';
    });
    FinProtector::forget();

    expect(finProtectorRegistryFindings('grid'))->toBe([])
        ->and($asked)->toBe(0)
        ->and($field->getTreeLayout())->toBe(TreeLayout::List)
        ->and($asked)->toBe(1);
});

it('reports a name under editor that is neither layout nor compact, and reads the two it knows', function (): void {
    config(['fin-protector.editor' => ['layout' => 'list', 'compact' => true, 'compat' => true]]);

    $field = finProtectorSettingsField($this->role);

    expect($field->getTreeLayout())->toBe(TreeLayout::List)
        ->and($field->isCompactTree())->toBeTrue()
        ->and(finProtectorRegistryFindings('editor'))->toBe([
            [FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'compat'], null],
        ])
        ->and(finProtectorRegistryFindings('editor.layout'))->toBe([])
        ->and(finProtectorRegistryFindings('editor.compact'))->toBe([]);
});

it('reports editor settings that are not an array, and draws the matrix with Filament\'s spacing', function (): void {
    config(['fin-protector.editor' => 'matrix']);

    $field = finProtectorSettingsField($this->role);

    expect($field->getTreeLayout())->toBe(TreeLayout::Matrix)
        ->and($field->isCompactTree())->toBeFalse()
        ->and(finProtectorRegistryFindings('editor'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'editor', 'expected' => 'array'], null],
        ]);

    $seen = finProtectorPartialSettings();
    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->assertOk();

    expect($seen->getArrayCopy())->toBe([['layout' => TreeLayout::Matrix, 'compact' => false]]);
});

it('resolves the layout and the spacing of the View page\'s entry as those of the field, on each panel', function (): void {
    config(['fin-protector.editor.layout' => 'list', 'fin-protector.editor.compact' => true]);

    $field = finProtectorSettingsField($this->role);
    $entry = finProtectorSettingsEntry(finProtectorSettingsViewPage($this->role));

    // The admin panel's plugin sets the spacing only: its layout comes from the config.
    FinProtectorPlugin::on(Filament::getPanel('admin'))->compactEditor(false);

    $expected = ['admin' => [TreeLayout::List, false], 'staff' => [TreeLayout::List, true], 'roles' => [TreeLayout::List, true]];

    foreach ($expected as $panel => [$layout, $compact]) {
        Filament::setCurrentPanel(Filament::getPanel($panel));

        expect($entry->getTreeLayout())->toBe($layout, $panel)
            ->and($entry->isCompactTree())->toBe($compact, $panel)
            ->and($field->getTreeLayout())->toBe($layout, $panel)
            ->and($field->isCompactTree())->toBe($compact, $panel);
    }

    FinProtectorPlugin::on(Filament::getPanel('admin'))->editorLayout(TreeLayout::Matrix);
    config(['fin-protector.editor.layout' => 'grid']);
    $expected = ['admin' => [TreeLayout::Matrix, false], 'staff' => [TreeLayout::Matrix, true], 'roles' => [TreeLayout::Matrix, true]];

    foreach ($expected as $panel => [$layout, $compact]) {
        Filament::setCurrentPanel(Filament::getPanel($panel));

        expect($entry->getTreeLayout())->toBe($layout, $panel)
            ->and($entry->isCompactTree())->toBe($compact, $panel)
            ->and($field->getTreeLayout())->toBe($layout, $panel)
            ->and($field->isCompactTree())->toBe($compact, $panel);
    }
});

it('hands the tree\'s partial the layout and the spacing it resolved, on the Create, Edit and View pages', function (): void {
    config(['fin-protector.editor.layout' => 'list', 'fin-protector.editor.compact' => true]);
    $seen = finProtectorPartialSettings();

    Livewire::test(CreateRoleForm::class)->assertOk();
    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->assertOk();

    // The View page is on the admin panel, whose plugin wins.
    FinProtectorPlugin::on(Filament::getPanel('admin'))->editorLayout(TreeLayout::Matrix)->compactEditor(false);
    finProtectorSettingsViewPage($this->role);

    expect($seen->getArrayCopy())->toBe([
        ['layout' => TreeLayout::List, 'compact' => true],
        ['layout' => TreeLayout::List, 'compact' => true],
        ['layout' => TreeLayout::Matrix, 'compact' => false],
    ]);
});

it('gives the tree\'s element on the edit page another key once the layout or the spacing changed, and keeps it while neither did', function (): void {
    // One page, so the part of the key that names the component stays as it is.
    $page = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()]);
    $matrix = finProtectorTreeKey($page->html());

    $unchanged = finProtectorTreeKey($page->set('data.name', 'renamed')->html());

    config(['fin-protector.editor.layout' => 'list']);
    $list = finProtectorTreeKey($page->set('data.name', 'renamed again')->html());

    config(['fin-protector.editor.compact' => true]);
    $compact = finProtectorTreeKey($page->set('data.name', 'renamed once more')->html());

    expect($matrix)->not->toBe('')
        ->and($unchanged)->toBe($matrix)
        ->and($list)->not->toBe('')
        ->and($list)->not->toBe($matrix)
        ->and($compact)->not->toBe('')
        ->and($compact)->not->toBe($list)
        ->and($compact)->not->toBe($matrix);
});

it('gives the tree\'s element on the View page another key once the layout or the spacing changed, and keeps it while neither did', function (): void {
    $plugin = FinProtectorPlugin::on(Filament::getPanel('admin'));
    // One page, so the part of the key that names the component stays as it is.
    $page = finProtectorSettingsViewPage($this->role);
    $matrix = finProtectorTreeKey($page->html());

    $unchanged = finProtectorTreeKey($page->call('$refresh')->html());

    $plugin->editorLayout(TreeLayout::List);
    $list = finProtectorTreeKey($page->call('$refresh')->html());

    $plugin->compactEditor();
    $compact = finProtectorTreeKey($page->call('$refresh')->html());

    // The config, where the plugin leaves it.
    $plugin->editorLayout(null);
    config(['fin-protector.editor.layout' => 'list']);
    $fromConfig = finProtectorTreeKey($page->call('$refresh')->html());

    expect($matrix)->not->toBe('')
        ->and($unchanged)->toBe($matrix)
        ->and($list)->not->toBe('')
        ->and($list)->not->toBe($matrix)
        ->and($compact)->not->toBe('')
        ->and($compact)->not->toBe($list)
        ->and($compact)->not->toBe($matrix)
        ->and($fromConfig)->toBe($compact);
});

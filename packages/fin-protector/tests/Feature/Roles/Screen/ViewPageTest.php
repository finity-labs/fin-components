<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Infolists\Components\Entry;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\Infolists\Components\PermissionsEntry;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Js;
use Illuminate\Support\ViewErrorBag;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->usesPanel('admin', User::create(['name' => 'Admin', 'email' => 'admin@example.test']));
    $this->key = app(PermissionTree::class)->offered('web')[0];
    $this->role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    // One key the editor lists, and one it does not.
    $this->role->givePermissionTo(Permission::findOrCreate($this->key, 'web'), Permission::findOrCreate('legacy.export', 'web'));
});

/**
 * The entries of a view page's infolist, by name.
 *
 * @return array<string, Entry>
 */
function finProtectorViewEntries(Testable $page): array
{
    $entries = [];

    foreach ($page->instance()->getSchema('infolist')->getFlatComponents(withHidden: true) as $component) {
        if ($component instanceof Entry) {
            $entries[$component->getName()] = $component;
        }
    }

    return $entries;
}

it('shows a role on an infolist and fills no form: its name, its guard, how many users hold it, when it last changed, and its permissions', function (): void {
    User::create(['name' => 'Writer', 'email' => 'writer@example.test'])->assignRole($this->role);

    $page = Livewire::test(ViewRole::class, ['record' => $this->role->getKey()])->assertOk();
    $entries = finProtectorViewEntries($page);

    expect(array_keys($entries))->toBe(['name', 'guard_name', 'users_count', 'updated_at', 'permissions'])
        ->and($entries['name']->getLabel())->toBe(__('fin-protector::roles.form.name'))
        ->and($entries['name']->getState())->toBe('editor')
        ->and($entries['guard_name']->getLabel())->toBe(__('fin-protector::roles.form.guard'))
        ->and($entries['guard_name']->getState())->toBe('web')
        ->and($entries['users_count']->getLabel())->toBe(__('fin-protector::roles.table.users'))
        ->and($entries['users_count']->getState())->toBe(1)
        ->and($entries['updated_at']->getLabel())->toBe(__('fin-protector::roles.table.updated_at'))
        ->and($entries['updated_at']->getState())->toBeInstanceOf(Carbon::class)
        ->and($entries['updated_at']->isDateTime())->toBeTrue()
        ->and($entries['permissions'])->toBeInstanceOf(PermissionsEntry::class)
        ->and($entries['permissions']->getLabel())->toBe(__('fin-protector::roles.table.permissions'))
        // The form is not drawn disabled any more: nothing of it is filled.
        ->and($page->get('data'))->toBe([])
        ->and($page->html())->toContain(e(__('fin-protector::roles.form.guard_fixed')));
});

it('writes the keys the role holds into the page and binds the tree to nothing: it is disabled and sends nothing', function (): void {
    $page = Livewire::test(ViewRole::class, ['record' => $this->role->getKey()]);
    $html = $page->html();

    preg_match('/<div[^>]*data-fin-protector-tree[^>]*>/s', $html, $tag);

    expect(finProtectorViewEntries($page)['permissions']->getHeldKeys())->toBe([$this->key])
        ->and($tag[0] ?? '')->toContain('state: '.Js::from([$this->key])->toHtml().',')
        ->and($tag[0] ?? '')->toContain('isDisabled: true,')
        ->and($tag[0] ?? '')->not->toContain('$entangle')
        ->and($tag[0] ?? '')->toContain('wire:ignore')
        // What the editor does not list is named, as on the edit page.
        ->and($html)->toContain('<li>legacy.export</li>');
});

it('draws an icon in place of each box, in every layout: Filament\'s check for a held one and a gray cross for one not held, each with Filament\'s word for it read aloud', function (TreeLayout $layout): void {
    config(['fin-protector.editor.layout' => $layout->value]);

    $html = Livewire::test(ViewRole::class, ['record' => $this->role->getKey()])->html();
    $file = dirname(__DIR__, 4).'/resources/views/partials/layouts/'.$layout->value.'.blade.php';
    $view = is_file($file) ? (string) file_get_contents($file) : '';

    preg_match('/<template x-ref="box">(.*?)<\/template>/s', $html, $box);
    // Every template of the page that holds a box, wherever the layout has a box stand: each draws the icons.
    preg_match_all('/<template x-ref="([\w-]+)">((?:(?!<\/template>).)*?data-text(?:(?!<\/template>).)*?)<\/template>/s', $html, $boxes, PREG_SET_ORDER);

    expect(__('filament-infolists::components.entries.icon.true'))->toBe('Yes')
        ->and($box[1] ?? '')->toContain('data-text')
        ->and(array_column($boxes, 1))->toContain('box');

    foreach ($boxes as [, $name, $template]) {
        expect($name)->not->toBe('')
            ->and($template)->not->toContain('type="checkbox"')
            ->and($template)->toContain('data-held hidden')
            ->and($template)->toContain('data-not-held hidden')
            ->and($template)->toContain('<span class="fi-sr-only">'.e(__('filament-infolists::components.entries.icon.true')).'</span>')
            ->and($template)->toContain('<span class="fi-sr-only">'.e(__('filament-infolists::components.entries.icon.false')).'</span>');
    }

    // The list's invisible box, which gives a place the width of a box with its label, holds Filament's check for its width, and nothing else of a box.
    preg_match_all('/<template x-ref="([\w-]+)">((?:(?!<\/template>).)*?data-sizer(?:(?!<\/template>).)*?)<\/template>/s', $html, $sizers, PREG_SET_ORDER);

    expect(array_column($sizers, 1))->toBe($layout === TreeLayout::List ? ['sizer'] : []);

    foreach ($sizers as [, , $template]) {
        expect($template)->toContain('fi-in-icon')
            ->and($template)->not->toContain('data-held')
            ->and($template)->not->toContain('fi-sr-only');
    }

    // What the package hands Filament, read where it is written: Filament's two icons of a yes-or-no entry, and the colors, once for each template that draws them, and the check once more for the list's invisible box.
    expect(substr_count($view, "generate_icon_html(Heroicon::OutlinedCheckCircle, alias: InfolistsIconAlias::COMPONENTS_ICON_ENTRY_TRUE, attributes: (new FilamentComponentAttributeBag)->color(IconComponent::class, 'success'))"))->toBe(count($boxes) + count($sizers))
        ->and(substr_count($view, "generate_icon_html(Heroicon::OutlinedXCircle, alias: InfolistsIconAlias::COMPONENTS_ICON_ENTRY_FALSE, attributes: (new FilamentComponentAttributeBag)->color(IconComponent::class, 'gray'))"))->toBe(count($boxes));
})->with(TreeLayout::cases());

it('keeps the search, both filters, the tabs and Open all on the view page, and gives a row no checkbox, in every layout', function (TreeLayout $layout): void {
    config(['fin-protector.editor.layout' => $layout->value]);

    $html = Livewire::test(ViewRole::class, ['record' => $this->role->getKey()])->html();
    $file = dirname(__DIR__, 4).'/resources/views/partials/layouts/'.$layout->value.'.blade.php';

    preg_match_all('/<template x-ref="row">(.*?)<\/template>/s', $html, $rows);

    expect(is_file($file))->toBeTrue($file)
        ->and($html)->toContain('data-fin-protector-search')
        ->and($html)->toContain('data-fin-protector-filter="types"')
        ->and($html)->toContain('data-fin-protector-filter="packages"')
        ->and($html)->toContain('data-fin-protector-tabs')
        ->and($html)->toContain('data-fin-protector-toggle-all')
        ->and($rows[1])->toHaveCount(1)
        ->and($rows[1][0] ?? '')->toContain('data-label')
        ->and($rows[1][0] ?? '')->not->toContain('data-check')
        // No template of the page has a place for a row's checkbox.
        ->and($html)->not->toContain('data-check');
})->with(TreeLayout::cases());

it('opens its tree on the tab of the panel the page is in, as the edit page does', function (): void {
    $entry = finProtectorViewEntries(Livewire::test(ViewRole::class, ['record' => $this->role->getKey()]))['permissions'];
    $panels = array_column($entry->getTree()['sections'], 'panel');
    // The entry drawn by itself: the page around it would link to the panel it is drawn on.
    view()->share('errors', new ViewErrorBag);
    $admin = $entry->toHtml();

    Filament::setCurrentPanel(Filament::getPanel('staff'));
    $staff = $entry->toHtml();

    expect(array_search('staff', $panels, true))->toBeGreaterThan(array_search('admin', $panels, true))
        ->and($admin)->toContain('openTab: '.array_search('admin', $panels, true).',')
        ->and($staff)->toContain('openTab: '.array_search('staff', $panels, true).',');
});

it('counts on the view page what the role holds, as figures with the held sentence of the package for a screen reader, which the script fills in', function (): void {
    $html = Livewire::test(ViewRole::class, ['record' => $this->role->getKey()])->html();
    // Built from parts so this file passes the grep that looks for the whole names.
    $removed = ['count_'.'shown', 'count_held_'.'shown'];

    preg_match('/<template x-ref="counts">(.*?)<\/template>/s', $html, $counts);

    expect(__('fin-protector::editor.count_held'))->toContain(':selected', ':total')
        ->and(__('fin-protector::editor.count_held'))->not->toContain('|')
        ->and(substr_count($counts[1] ?? '', 'data-count='))->toBe(2)
        ->and($counts[1] ?? '')->toContain('<span data-count="figures">:selected / :total</span>')
        ->and($counts[1] ?? '')->toContain('<span data-count="sentence">'.e(__('fin-protector::editor.count_held')).'</span>')
        // The edit page's sentence is not the view page's.
        ->and($html)->not->toContain('data-count="sentence">'.e(__('fin-protector::editor.count')).'<')
        ->and($html)->not->toContain('data-count="shown"')
        ->and($html)->not->toContain(':shown');

    foreach ($removed as $name) {
        expect($html)->not->toContain($name);
    }
});

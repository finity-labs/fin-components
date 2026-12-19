<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Infolists\Components\Entry;
use FinityLabs\FinProtector\Editor\PermissionTree;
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

it('draws an icon in place of each box: Filament\'s check for a held one and a gray cross for one not held, each with Filament\'s word for it read aloud', function (): void {
    $html = Livewire::test(ViewRole::class, ['record' => $this->role->getKey()])->html();
    $view = (string) file_get_contents(dirname(__DIR__, 4).'/resources/views/partials/permission-tree.blade.php');

    preg_match('/<template x-ref="box">(.*?)<\/template>/s', $html, $box);

    expect(__('filament-infolists::components.entries.icon.true'))->toBe('Yes')
        ->and($box[1] ?? '')->not->toContain('type="checkbox"')
        ->and($box[1] ?? '')->toContain('data-held hidden')
        ->and($box[1] ?? '')->toContain('data-not-held hidden')
        ->and($box[1] ?? '')->toContain('<span class="fi-sr-only">'.e(__('filament-infolists::components.entries.icon.true')).'</span>')
        ->and($box[1] ?? '')->toContain('<span class="fi-sr-only">'.e(__('filament-infolists::components.entries.icon.false')).'</span>')
        // What the package hands Filament, read where it is written: Filament's two icons of a yes-or-no entry, and the colors.
        ->and($view)->toContain("generate_icon_html(Heroicon::OutlinedCheckCircle, alias: InfolistsIconAlias::COMPONENTS_ICON_ENTRY_TRUE, attributes: (new FilamentComponentAttributeBag)->color(IconComponent::class, 'success'))")
        ->and($view)->toContain("generate_icon_html(Heroicon::OutlinedXCircle, alias: InfolistsIconAlias::COMPONENTS_ICON_ENTRY_FALSE, attributes: (new FilamentComponentAttributeBag)->color(IconComponent::class, 'gray'))");
});

it('keeps the search, both filters, the tabs and Open all on the view page, and gives a row no checkbox', function (): void {
    $html = Livewire::test(ViewRole::class, ['record' => $this->role->getKey()])->html();

    preg_match('/<template x-ref="row">(.*?)<\/template>/s', $html, $row);

    expect($html)->toContain('data-fin-protector-search')
        ->and($html)->toContain('data-fin-protector-filter="types"')
        ->and($html)->toContain('data-fin-protector-filter="packages"')
        ->and($html)->toContain('data-fin-protector-tabs')
        ->and($html)->toContain('data-fin-protector-toggle-all')
        ->and($row[1] ?? '')->toContain('data-label')
        ->and($row[1] ?? '')->not->toContain('data-check');
});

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

it('counts on the view page what the role holds, in lines of the package that the script fills in', function (): void {
    $html = Livewire::test(ViewRole::class, ['record' => $this->role->getKey()])->html();

    foreach (['plain' => 'count_held', 'shown' => 'count_held_shown'] as $kind => $line) {
        expect(__('fin-protector::editor.'.$line))->toContain(':selected', ':total')
            ->and(__('fin-protector::editor.'.$line))->not->toContain('|')
            ->and($html)->toContain('data-count="'.$kind.'">'.e(__('fin-protector::editor.'.$line)).'<');
    }

    expect(__('fin-protector::editor.count_held_shown'))->toContain(':shown')
        ->and(__('fin-protector::editor.count_held'))->not->toContain(':shown')
        ->and($html)->not->toContain('data-count="plain">'.e(__('fin-protector::editor.count')).'<');
});

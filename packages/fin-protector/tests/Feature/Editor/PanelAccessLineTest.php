<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * The line under the row that opens a panel, which says that the role
 * cannot open it, and the box as the role form saves it.
 */
beforeEach(function (): void {
    config()->set('fin-protector.panels', []);
    FinProtector::forget();

    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->usesPanel('admin', User::create(['name' => 'Admin', 'email' => 'admin@example.test']));
});

it('hands the script one hidden line in every layout, editable or read only, in the app\'s language', function (TreeLayout $layout, bool $isReadOnly): void {
    // The form the tree is drawn over stands on the roles panel.
    $this->usesPanel('roles', User::create(['name' => 'Second admin', 'email' => 'second@example.test']));

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $line = trim(finProtectorTemplate(finProtectorDrawnTree($role, $layout, false, $isReadOnly), 'closed'));

    expect($line)->toStartWith('<p ')
        ->toContain('data-fin-protector-note="closed"')
        ->toContain('role="status"')
        ->toContain(' hidden>')
        ->toEndWith('>This role can&#039;t open this panel.</p>');

    app()->setLocale('de');

    expect(finProtectorTemplate(finProtectorDrawnTree($role, $layout, false, $isReadOnly), 'closed'))->toContain('>Diese Rolle kann dieses Panel nicht öffnen.</p>');
})->with([
    'matrix' => [TreeLayout::Matrix, false],
    'list' => [TreeLayout::List, false],
    'cards' => [TreeLayout::Cards, false],
    'matrix, read only' => [TreeLayout::Matrix, true],
]);

it('puts the line under the row that opens the panel and shows it by the tab\'s boxes alone, with no request', function (): void {
    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');

    expect($script)
        // Only the row that opens a panel gets the line, and only where its box can be ticked.
        ->toContain('if (row.opens && isOffered(row.boxes[0])) {')
        ->toContain("const closed = note('closed', null, `\${id}-closed`)")
        // The line knows its tab and its key, and nothing of another tab.
        ->toContain('closed.dataset.finProtectorClosed = `${sectionOf.get(group.id)}:${row.boxes[0][0]}`')
        ->toContain('line.hidden = isTicked(key) || !scopes.sections[section].keys.some((other) => other !== key && isTicked(other))')
        ->and(substr_count($script, 'this.syncClosed()'))->toBe(1)
        ->and($script)->not->toContain('$wire.call(\'closed');
});

it('names the row in the app\'s language', function (): void {
    app()->setLocale('de');
    FinProtector::forget();

    expect(FinProtector::permissions()['admin-panel.access']->label)->toBe('Panel-Zugriff');
});

it('saves the box as any other: the row is created with the key as written, and held by the role', function (string $key, array $panels): void {
    config()->set('fin-protector.panels', $panels);
    FinProtector::forget();

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->set('data.permissions', [$key])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($role->fresh()->permissions->pluck('name')->all())->toBe([$key])
        ->and(Permission::where('name', $key)->where('guard_name', 'web')->count())->toBe(1);

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->assertSet('data.permissions', [$key])
        ->set('data.permissions', [])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($role->fresh()->permissions)->toHaveCount(0);
})->with([
    'the built key' => ['admin-panel.access', []],
    'a key pinned in another package\'s form' => ['View:AdminPanel', ['admin' => ['access' => 'View:AdminPanel']]],
    'a pinned key with capitals and blanks' => ['Access Admin Panel', ['admin' => ['access' => 'Access Admin Panel']]],
]);

it('takes no access box that the form did not offer', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => false]]);
    FinProtector::forget();

    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['admin-panel.access'])
        ->call('save');

    expect($role->fresh()->permissions)->toHaveCount(0)
        ->and(Permission::where('name', 'admin-panel.access')->count())->toBe(0);
});

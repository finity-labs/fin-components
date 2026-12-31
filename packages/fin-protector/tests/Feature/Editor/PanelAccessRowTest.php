<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Member;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\AsksOnePanel;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\CallsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\CallsOwnHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildAddsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildOverrulesParent;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\NoInterface;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\TraitsMethodRenamed;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

/**
 * The row that opens a panel, in the tree the role form draws: first on the
 * panel's own tab, in a group of its own with no heading, with one box like
 * any other. admin, staff and roles are on web, backoffice on its own guard.
 */
beforeEach(function (): void {
    config()->set('fin-protector.panels', []);
});

/**
 * The tree of a guard, read again, and the first row of each of its tabs as
 * [group id, group heading, row, the keys of its boxes], by panel.
 *
 * @return array{tree: array<string, mixed>, first: array<string, array{0: string, 1: string|null, 2: array<string, mixed>, 3: list<string>}>}
 */
function finProtectorAccessTree(string $guard = 'web'): array
{
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for($guard, [], true);
    $first = [];

    foreach ($tree['sections'] as $section) {
        $group = $section['groups'][0];
        $row = $group['rows'][0];

        $first[$section['panel']] = [$group['id'], $group['label'], $row, array_map(static fn (array $box): string => is_int($box[0]) ? $tree['keys'][$box[0]] : $box[0], $row['boxes'])];
    }

    return ['tree' => $tree, 'first' => $first];
}

/**
 * Every box of a tree as [tab, group heading, row, box].
 *
 * @param  array<string, mixed>  $tree
 *
 * @return list<array{0: string, 1: string|null, 2: array<string, mixed>, 3: array<int, mixed>}>
 */
function finProtectorAccessCells(array $tree): array
{
    $cells = [];

    foreach ($tree['sections'] as $section) {
        foreach ($section['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                foreach ($row['boxes'] as $box) {
                    $cells[] = [$section['label'], $group['label'], $row, $box];
                }
            }
        }
    }

    return $cells;
}

it('draws the row first on every panel\'s tab, in a group of its own with no heading and one box', function (): void {
    ['tree' => $tree, 'first' => $first] = finProtectorAccessTree();

    expect(array_keys($first))->toBe(['admin', 'staff', 'roles']);

    foreach (['admin' => 'admin-panel.access', 'staff' => 'staff-panel.access', 'roles' => 'roles-panel.access'] as $panel => $key) {
        [$group, $heading, $row, $keys] = $first[$panel];

        expect($heading)->toBeNull()
            ->and($group)->toEndWith('g0')
            ->and($keys)->toBe([$key])
            ->and($row['label'])->toBe('Panel access')
            ->and($row['type'])->toBe('custom')
            ->and($row['opens'])->toBeTrue()
            ->and($tree['labels'][$row['boxes'][0][1]])->toBe('Panel access');
    }

    // The group holds that one row and nothing else, and the rows without a group follow in a group of their own.
    expect($tree['sections'][0]['groups'][0]['rows'])->toHaveCount(1)
        ->and($tree['sections'][0]['groups'][0]['size'])->toBe(1)
        ->and($tree['sections'][0]['groups'][1]['label'])->toBeNull()
        ->and($tree['sections'][0]['groups'][1]['rows'][0]['label'])->toBe('Export media');
});

it('offers the key with the tab\'s other keys, on the panel\'s guard and on no other', function (): void {
    $web = app(PermissionTree::class)->offered('web');
    $backoffice = app(PermissionTree::class)->offered('backoffice');

    expect(array_values(array_intersect($web, ['admin-panel.access', 'staff-panel.access', 'roles-panel.access', 'backoffice-panel.access'])))->toBe(['admin-panel.access', 'roles-panel.access', 'staff-panel.access'])
        ->and(array_values(array_intersect($backoffice, ['admin-panel.access', 'staff-panel.access', 'roles-panel.access', 'backoffice-panel.access'])))->toBe(['backoffice-panel.access'])
        ->and(finProtectorAccessTree('backoffice')['first']['backoffice'][3])->toBe(['backoffice-panel.access'])
        ->and(app(PermissionTree::class)->disabled('web'))->toBe([]);
});

it('counts the box with the tab\'s boxes: one more key offered for every panel that asks', function (): void {
    $asking = count(app(PermissionTree::class)->offered('web'));

    config()->set('fin-protector.panels', ['admin' => ['access' => false], 'staff' => ['access' => false], 'roles' => ['access' => false]]);
    FinProtector::forget();

    expect($asking - count(app(PermissionTree::class)->offered('web')))->toBe(3);
});

it('draws a tab without the row for a panel that asks for none or is closed by its key, and no tab for one left out', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => false], 'roles' => ['access' => '123']]);
    config()->set('fin-protector.exclude_panels', ['staff']);

    ['tree' => $tree, 'first' => $first] = finProtectorAccessTree();

    expect(array_keys($first))->toBe(['admin', 'roles'])
        ->and($first['admin'][2]['opens'] ?? false)->toBeFalse()
        ->and($first['admin'][2]['label'])->toBe('Export media')
        ->and($first['roles'][2]['opens'] ?? false)->toBeFalse()
        ->and(array_filter($tree['keys'], static fn (string $key): bool => str_ends_with($key, 'panel.access')))->toBe([]);
});

it('marks the row while the user model of the panel\'s guard does not ask for the key', function (string $model, ?string $mark): void {
    config()->set('auth.providers.users.model', $model);

    $first = finProtectorAccessTree()['first'];

    expect($first['admin'][2]['mark'] ?? null)->toBe($mark)
        ->and($first['staff'][2]['mark'] ?? null)->toBe($mark)
        ->and(finProtectorAccessTree('backoffice')['first']['backoffice'][2]['mark'] ?? null)->toBe($mark);
})->with([
    'the test base\'s model, which says yes to everyone' => [User::class, 'unenforced'],
    'a model with the trait in force' => [Member::class, null],
    'the trait without Filament\'s interface' => [NoInterface::class, 'unenforced'],
    'a method of its own that calls the trait\'s helper' => [CallsHelper::class, null],
    'a method of its own that calls a helper which hides the trait\'s' => [CallsOwnHelper::class, 'unenforced'],
    'a child that only adds a helper which hides the trait\'s' => [ChildAddsHelper::class, 'unenforced'],
    // None of this harness's panels is the one such a method asks the helper for, and none is marked.
    'a method of its own that calls the trait\'s helper for another panel alone' => [AsksOnePanel::class, null],
    'a child whose own condition overrules the trait\'s method it hands on to' => [ChildOverrulesParent::class, null],
    'a method of its own that calls the trait\'s method under another name' => [TraitsMethodRenamed::class, 'unenforced'],
]);

it('keeps the row as the one that opens the panel while it is marked, so the line under it is drawn whether or not the user model asks for the key', function (string $model, ?string $mark): void {
    config()->set('auth.providers.users.model', $model);

    $first = finProtectorAccessTree()['first'];

    foreach (['admin', 'staff', 'roles'] as $panel) {
        expect($first[$panel][2]['mark'] ?? null)->toBe($mark)
            ->and($first[$panel][2]['opens'])->toBeTrue();
    }

    // The page has the line's template whatever the mark says, and the script gives the line to every row that opens a panel and can be ticked.
    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.test']));

    $page = finProtectorDrawnTree(Role::create(['name' => 'editor', 'guard_name' => 'web']), TreeLayout::Matrix, false, false);

    expect(trim(finProtectorTemplate($page, 'closed')))->toEndWith('>This role can&#039;t open this panel.</p>')
        ->and((string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js'))->toContain('if (row.opens && isOffered(row.boxes[0])) {');
})->with([
    'the test base\'s model, which says yes to everyone: marked' => [User::class, 'unenforced'],
    'a model with the trait in force: no mark' => [Member::class, null],
]);

it('draws a pinned key exactly as written', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => 'View:AdminPanel']]);

    $first = finProtectorAccessTree()['first'];

    expect($first['admin'][3])->toBe(['View:AdminPanel'])
        ->and($first['admin'][2]['label'])->toBe('Panel access')
        ->and($first['staff'][3])->toBe(['staff-panel.access']);
});

it('draws one box on both tabs for a key two panels are pinned to, and says on each that it is shared', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => 'open-office'], 'staff' => ['access' => 'open-office']]);

    ['tree' => $tree, 'first' => $first] = finProtectorAccessTree();

    expect($first['admin'][3])->toBe(['open-office'])
        ->and($first['staff'][3])->toBe(['open-office'])
        ->and($first['admin'][2]['boxes'][0][0])->toBe($first['staff'][2]['boxes'][0][0])
        ->and($first['admin'][2]['shared'])->toBe(['Shared with the Staff panel'])
        ->and($first['staff'][2]['shared'])->toBe(['Shared with the Admin panel'])
        ->and(array_count_values($tree['keys'])['open-office'])->toBe(1);
});

it('draws a custom entry whose key opens a panel as that panel\'s row, with the entry\'s texts, and not among the rows without a group', function (string $key, array $panels): void {
    config()->set('fin-protector.panels', $panels);
    config()->set('fin-protector.custom', [$key => ['label' => 'Open the office', 'description' => 'Lets a role into the panel.']]);

    ['tree' => $tree, 'first' => $first] = finProtectorAccessTree();
    $elsewhere = [];

    foreach (finProtectorAccessCells($tree) as [$section, , $row, $cell]) {
        if (($tree['keys'][$cell[0]] ?? null) === $key && ! ($row['opens'] ?? false)) {
            $elsewhere[] = $section;
        }
    }

    expect($first['admin'][3])->toBe([$key])
        ->and($first['admin'][2]['label'])->toBe('Open the office')
        ->and($first['admin'][2]['description'])->toBe('Lets a role into the panel.')
        ->and($first['admin'][2]['opens'])->toBeTrue()
        ->and($elsewhere)->toBe([]);

    // On a guard with no panel the key opens, the entry is what it was before a panel asked for it: a box without a group under General.
    $other = finProtectorAccessTree('backoffice')['tree'];
    $there = [];

    foreach (finProtectorAccessCells($other) as [$section, $group, $row, $cell]) {
        if (($other['keys'][$cell[0]] ?? null) === $key) {
            $there[] = [$section, $group, $row['label'], $row['opens'] ?? false];
        }
    }

    expect($there)->toBe([['General', null, 'Open the office', false]])
        ->and(app(PermissionTree::class)->offered('backoffice'))->toContain($key);
})->with([
    'a pinned key' => ['Access Admin Panel', ['admin' => ['access' => 'Access Admin Panel']]],
    'the built key' => ['admin-panel.access', []],
]);

it('draws a pinned key that is another class\'s key in both places, as the same box', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => 'post.viewAny']]);

    ['tree' => $tree, 'first' => $first] = finProtectorAccessTree();
    $places = [];

    foreach (finProtectorAccessCells($tree) as [$section, , $row, $cell]) {
        if (($tree['keys'][$cell[0]] ?? null) === 'post.viewAny') {
            $places[] = [$section, $row['label']];
        }
    }

    expect($first['admin'][3])->toBe(['post.viewAny'])
        ->and($places)->toContain(['Admin panel', 'Panel access'], ['Admin panel', 'Posts'])
        ->and($first['admin'][2]['shared'])->toContain('The same permission as Posts');
});

it('draws a pinned key that cannot be ticked as a box that says why, and gives it no place among the keys', function (string $pinned, string $character): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => $pinned]]);

    ['tree' => $tree, 'first' => $first] = finProtectorAccessTree();

    expect($first['admin'][2]['boxes'])->toBe([[$pinned, $first['admin'][2]['boxes'][0][1], 'character', $character]])
        ->and($first['admin'][2]['opens'])->toBeTrue()
        ->and($tree['keys'])->not->toContain($pinned)
        ->and(app(PermissionTree::class)->disabled('web'))->toBe([$pinned => ['character', $character]]);
})->with([
    'a pipe' => ['a|b', '|'],
    'a star' => ['*', '*'],
]);

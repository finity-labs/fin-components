<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesEveryOrderKey;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesSomePostKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Scale\SyntheticDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * The editor on a made-up registry of about that many permissions, with the
 * two fixture policies registered, so its rows carry marks.
 */
function finProtectorAtScale(int $permissions): void
{
    SyntheticDiscovery::$permissions = $permissions;
    config()->set('fin-protector.resolvers.discovery', SyntheticDiscovery::class);
    Gate::policy(Post::class, NamesSomePostKeys::class);
    Gate::policy(Order::class, NamesEveryOrderKey::class);
    FinProtector::forget();
}

/**
 * How often each thing this phase added to a row is in the tree.
 *
 * @param  array<string, mixed>  $tree
 *
 * @return array<string, int>
 */
function finProtectorRowExtras(array $tree): array
{
    $counts = array_fill_keys(['rows', 'description', 'class', 'twin', 'mark', 'detail', 'shared'], 0);

    foreach ($tree['sections'] as $section) {
        foreach ($section['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $counts['rows']++;

                foreach (['description', 'class', 'twin', 'mark', 'detail', 'shared'] as $field) {
                    $counts[$field] += isset($row[$field]) ? 1 : 0;
                }
            }
        }
    }

    return $counts;
}

it('hands the page 500 permissions with everything a row can carry in under 64 KB, as the page holds it with debug off', function (): void {
    finProtectorAtScale(500);

    $tree = app(PermissionTree::class)->for('web');
    $extras = finProtectorRowExtras($tree);
    // What @js() writes into the x-data attribute, escaped as Blade escapes it.
    $inThePage = e((string) Js::from($tree));

    expect(count($tree['keys']))->toBeGreaterThanOrEqual(500)
        ->and($tree['boxes'])->toBeGreaterThanOrEqual(count($tree['keys']))
        ->and($tree['details'])->toBe([])
        // With debug off no row says that it has a detail.
        ->and($extras['detail'])->toBe(0)
        // The made-up registry has every kind of row the bar is about. A registry without them would pass with nothing to carry.
        ->and($extras['description'])->toBeGreaterThan(10)
        ->and($extras['class'])->toBeGreaterThan(50)
        ->and($extras['twin'])->toBe(2)
        ->and($extras['mark'])->toBeGreaterThan(30)
        ->and($extras['shared'])->toBeGreaterThan(10)
        ->and(strlen($inThePage))->toBeLessThan(64 * 1024);
});

it('hands the page those 500 permissions in under 8 KB once a server compresses it', function (): void {
    finProtectorAtScale(500);

    expect(strlen((string) gzencode(e((string) Js::from(app(PermissionTree::class)->for('web'))), 6)))->toBeLessThan(8 * 1024);
})->skip(! function_exists('gzencode'), 'PHP has no zlib here.');

it('sends each of the 500 keys once, however many rows and panels draw it', function (): void {
    finProtectorAtScale(500);

    $tree = app(PermissionTree::class)->for('web', [], true);
    $json = json_encode($tree, JSON_THROW_ON_ERROR);

    expect($tree['boxes'])->toBeGreaterThan(count($tree['keys']));

    foreach ($tree['keys'] as $key) {
        expect(substr_count($json, json_encode($key, JSON_THROW_ON_ERROR)))->toBe(1, $key);
    }
});

it('keeps the ticks and the tree\'s element when a save fails, and stores nothing of it', function (): void {
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.com']));
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    Role::create(['name' => 'taken', 'guard_name' => 'web']);

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()]);
    preg_match('/<div[^>]*data-fin-protector-tree[^>]*wire:key="([^"]+)"|wire:key="([^"]+)"[^>]*data-fin-protector-tree/s', $page->html(), $before);

    $page->set('data.permissions', ['post.publish', 'thing.view'])
        ->set('data.name', '')
        ->call('save')
        ->assertHasErrors(['data.name']);

    preg_match('/<div[^>]*data-fin-protector-tree[^>]*wire:key="([^"]+)"|wire:key="([^"]+)"[^>]*data-fin-protector-tree/s', $page->html(), $after);

    // The element keeps its key, so Livewire leaves it alone: the browser's ticks, its search and its open groups stay as they are.
    expect($before[0] ?? '')->not->toBe('')
        ->and($after[0] ?? '')->toBe($before[0])
        // What the browser sent is still the field's state, for the save that follows.
        ->and($page->get('data.permissions'))->toBe(['post.publish', 'thing.view'])
        ->and($role->fresh()->permissions()->count())->toBe(0);

    $page->set('data.name', 'editor')->call('save')->assertHasNoErrors();

    expect($role->fresh()->permissions()->pluck('name')->sort()->values()->all())->toBe(['post.publish', 'thing.view']);
});

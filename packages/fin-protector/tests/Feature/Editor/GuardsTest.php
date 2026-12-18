<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Editor\CollisionLines;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Roles\RolePermissionWriter;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\CallbackPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Shop\OrderItems\OrderItemResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Where a key is drawn for a guard: "section / row / box", one line per box.
 *
 * @return list<string>
 */
function finProtectorPlacesOf(string $key, string $guard): array
{
    $tree = app(PermissionTree::class)->for($guard);
    $places = [];

    foreach ($tree['sections'] as $section) {
        foreach ($section['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                foreach ($row['boxes'] as $cell) {
                    if (! isset($cell[2]) && $tree['keys'][$cell[0]] === $key) {
                        $places[] = $section['label'].' / '.$row['label'].' ('.$row['type'].') / '.$tree['labels'][$cell[1]];
                    }
                }
            }
        }
    }

    return $places;
}

/**
 * The permission rows a role holds, as "name@guard", in the order they were made.
 *
 * @return list<string>
 */
function finProtectorRowsOf(Role $role): array
{
    return $role->permissions()->orderBy('id')->get()->map(fn (Permission $row): string => $row->name.'@'.$row->guard_name)->all();
}

beforeEach(function (): void {
    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->usesPanel('admin', User::create(['name' => 'Admin', 'email' => 'admin@example.test']));
});

it('gives a custom key from the config a box under General for a guard that sees no row with it', function (): void {
    // The key a resource on the other guard's panel builds, written into the config as a custom permission too.
    expect(app(PermissionTree::class)->offered('backoffice'))->toContain('shop.order-item.create')
        ->and(app(PermissionTree::class)->offered('web'))->not->toContain('shop.order-item.create');

    config()->set('fin-protector.custom', ['shop.order-item.create' => []]);
    FinProtector::forget();

    expect(app(PermissionTree::class)->offered('web'))->toContain('shop.order-item.create')
        ->and(finProtectorPlacesOf('shop.order-item.create', 'web'))->toBe(['General / Order Items (custom) / Create'])
        // Where the row is drawn the key keeps its one box there.
        ->and(finProtectorPlacesOf('shop.order-item.create', 'backoffice'))->toBe(['Backoffice panel / Order Items (resource) / Create'])
        // A key no config names is offered only where its row is.
        ->and(app(PermissionTree::class)->offered('web'))->not->toContain('shop.order-item.update');
});

it('draws a plugin\'s custom key on the plugin\'s own panel for a guard that sees no row with it', function (): void {
    Filament::getPanel('staff')->plugins([new CallbackPlugin('second', fn (): array => ['shop.order-item.view' => []])]);
    FinProtector::forget();

    expect(finProtectorPlacesOf('shop.order-item.view', 'web'))->toBe(['Staff panel / Order Items (custom) / View'])
        ->and(finProtectorPlacesOf('shop.order-item.view', 'backoffice'))->toBe(['Backoffice panel / Order Items (resource) / View']);
});

it('cuts the collision notice to what the role\'s guard is offered', function (): void {
    // Two spellings of one key, both on the other guard's panel only.
    config()->set('fin-protector.overrides', [OrderItemResource::class => ['keys' => ['view' => 'Shop.Order-Item.ViewAny']]]);
    FinProtector::forget();

    $lines = app(CollisionLines::class);
    $web = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $office = Role::create(['name' => 'agent', 'guard_name' => 'backoffice']);
    $field = fn (Role $role) => Livewire::test(EditRole::class, ['record' => $role->getKey()])->instance()->form->getFlatFields()['permissions'];

    expect($lines->all())->toHaveCount(1)
        ->and($lines->for('backoffice'))->toBe($lines->all())
        ->and($lines->for('web'))->toBe([])
        ->and($field($web)->getCollisionLines())->toBe([])
        ->and($field($office)->getCollisionLines())->toBe($lines->all());
});

it('names only the rows a guard draws in a sentence about boxes that move together, and has no such sentence where the guard draws fewer than two', function (): void {
    // Order Items sits on the backoffice panel only, Things and Posts on web panels only. All three are given one key, which is one permission row per guard in the database.
    config()->set('fin-protector.overrides', [
        OrderItemResource::class => ['keys' => ['view' => 'thing.view']],
        PostResource::class => ['keys' => ['view' => 'thing.view']],
    ]);
    FinProtector::forget();

    $lines = app(CollisionLines::class);
    $say = fn (array $entries): array => array_map(fn (array $entry): string => trans_choice($entry['line'], $entry['count'], $entry['parameters']), $entries);
    $web = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $office = Role::create(['name' => 'agent', 'guard_name' => 'backoffice']);
    $field = fn (Role $role) => Livewire::test(EditRole::class, ['record' => $role->getKey()])->instance()->form->getFlatFields()['permissions'];

    expect($say($lines->all()))->toBe(['Posts, Things and Order Items are one permission, thing.view. Ticking one ticks the others.'])
        ->and($say($lines->for('web')))->toBe(['Posts and Things are one permission, thing.view. Ticking one ticks the other.'])
        ->and($say($lines->for('backoffice')))->toBe([])
        ->and($say($field($web)->getCollisionLines()))->toBe($say($lines->for('web')))
        ->and($field($office)->getCollisionLines())->toBe([])
        // The small print still lists every class that claims the key, for whoever fixes it.
        ->and($lines->for('web')[0]['sources'])->toBe($lines->all()[0]['sources']);
});

it('names a custom permission with the one row a guard draws, and has no sentence for a guard that draws the custom box alone', function (): void {
    // The key Order Items builds on the backoffice panel, written into the config as a custom permission too: the web guard gets a box under General and no row.
    config()->set('fin-protector.custom', ['shop.order-item.create' => []]);
    FinProtector::forget();

    $lines = app(CollisionLines::class);
    $say = fn (array $entries): array => array_map(fn (array $entry): string => trans_choice($entry['line'], $entry['count'], $entry['parameters']), $entries);

    expect($say($lines->all()))->toBe(['Order Items and a custom permission in the config are one permission, shop.order-item.create. A role that holds it holds both.'])
        ->and($say($lines->for('backoffice')))->toBe($say($lines->all()))
        ->and(app(PermissionTree::class)->offered('web'))->toContain('shop.order-item.create')
        ->and($lines->for('web'))->toBe([]);
});

it('keeps a collision over a key every guard is offered in the notice of every guard', function (): void {
    config()->set('fin-protector.custom', ['view' => []]);
    FinProtector::forget();

    $lines = app(CollisionLines::class);

    expect($lines->all())->toHaveCount(1)
        ->and($lines->for('web'))->toBe($lines->all())
        ->and($lines->for('backoffice'))->toBe($lines->all());
});

it('keeps a collision in the notice when its keys are drawn as boxes nobody can tick', function (): void {
    // Two spellings of one key, and spatie can use neither: both are drawn disabled on the web guard.
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => 'thing|view', 'create' => 'Thing|View']]]);
    FinProtector::forget();

    $lines = app(CollisionLines::class);

    expect(array_map(strval(...), array_keys(app(PermissionTree::class)->disabled('web'))))->toContain('thing|view', 'Thing|View')
        ->and($lines->all())->toHaveCount(1)
        ->and($lines->for('web'))->toBe($lines->all())
        ->and($lines->for('backoffice'))->toBe([]);
});

it('leaves a row of another guard out of the state and names it with its guard', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->permissions()->attach(Permission::create(['name' => 'acme.export', 'guard_name' => 'backoffice'])->getKey());
    $role->permissions()->attach(Permission::create(['name' => 'legacy.export', 'guard_name' => 'backoffice'])->getKey());
    $role->givePermissionTo(Permission::create(['name' => 'thing.view', 'guard_name' => 'web']));
    $role->givePermissionTo(Permission::create(['name' => 'legacy.import', 'guard_name' => 'web']));

    $page = Livewire::test(EditRole::class, ['record' => $role->getKey()]);
    $field = $page->instance()->form->getFlatFields()['permissions'];

    expect(app(PermissionTree::class)->offered('web'))->toContain('acme.export', 'thing.view')
        // The box of the name is not ticked: the role does not hold this guard's permission of that name.
        ->and($page->get('data.permissions'))->toBe(['thing.view'])
        // In whatever order the database hands the rows over.
        ->and($field->getHeldNames())->toEqualCanonicalizing(['thing.view', 'legacy.import'])
        ->and($field->getUnlistedNames())->toBe(['acme.export (backoffice)', 'legacy.export (backoffice)', 'legacy.import']);
});

it('saves a role that holds another guard\'s row under an offered name, and never takes that row', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->permissions()->attach(Permission::create(['name' => 'acme.export', 'guard_name' => 'backoffice'])->getKey());

    $save = fn (array $ticked) => Livewire::test(EditRole::class, ['record' => $role->getKey()])->set('data.permissions', $ticked)->call('save')->assertHasNoFormErrors();

    Livewire::test(EditRole::class, ['record' => $role->getKey()])->call('save')->assertHasNoFormErrors();

    expect(finProtectorRowsOf($role))->toBe(['acme.export@backoffice']);

    // Ticking the box creates this guard's own row and gives it.
    $save(['acme.export', 'thing.view']);

    expect(finProtectorRowsOf($role))->toBe(['acme.export@backoffice', 'acme.export@web', 'thing.view@web']);

    // Unticking it takes this guard's row and leaves the other guard's.
    $save([]);

    expect(finProtectorRowsOf($role))->toBe(['acme.export@backoffice']);
});

it('never revokes a row of another guard through the writer, whatever is offered', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->permissions()->attach(Permission::create(['name' => 'acme.export', 'guard_name' => 'backoffice'])->getKey());
    $role->givePermissionTo(Permission::create(['name' => 'thing.view', 'guard_name' => 'web']));

    app(RolePermissionWriter::class)->apply($role, [], ['acme.export', 'thing.view']);

    expect(finProtectorRowsOf($role))->toBe(['acme.export@backoffice']);
});

it('tells who edits a role without a guard why nothing can be ticked, and throws nothing', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::create(['name' => 'thing.update', 'guard_name' => 'web']));
    Role::query()->whereKey($role->getKey())->update(['guard_name' => '']);

    // What it holds is a row of a guard that is not its own: named, and no tick. Nothing ticked is nothing to write, so the name can still be changed.
    $page = Livewire::test(EditRole::class, ['record' => $role->getKey()]);

    expect($page->get('data.permissions'))->toBe([])
        ->and($page->instance()->form->getFlatFields()['permissions']->getUnlistedNames())->toBe(['thing.update (web)']);

    $page->fillForm(['name' => 'renamed'])->call('save')->assertHasNoFormErrors();

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->set('data.permissions', ['thing.view'])
        ->call('save')
        ->assertHasFormErrors(['permissions' => __('fin-protector::editor.validation.no_guard')]);

    expect(__('fin-protector::editor.validation.no_guard'))->toBe('This role has no guard, so no permission can be given to it here. Give the role a guard first.')
        ->and($role->fresh()->name)->toBe('renamed')
        ->and(finProtectorRowsOf($role))->toBe(['thing.update@web'])
        ->and(Permission::query()->count())->toBe(1);
});

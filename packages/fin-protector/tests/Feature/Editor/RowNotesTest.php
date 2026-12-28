<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesEveryOrderKey;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesSomePostKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * The rows under one heading as "group / label" => row, with "-" for no
 * group and " (2)" behind a label the group has a second time.
 *
 * @param  array<string, mixed>  $tree
 *
 * @return array<string, array<string, mixed>>
 */
function finProtectorRowsUnder(array $tree, string $heading): array
{
    $rows = [];

    foreach ($tree['sections'] as $section) {
        if ($section['label'] !== $heading) {
            continue;
        }

        foreach ($section['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $name = ($group['label'] ?? '-').' / '.$row['label'];
                $rows[isset($rows[$name]) ? $name.' (2)' : $name] = $row;
            }
        }
    }

    return $rows;
}

it('marks a resource row by its model\'s policy: none where there is no policy, custom where the policy has rules of its own, and nothing where it names every key', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);
    Gate::policy(Order::class, NamesEveryOrderKey::class);
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for('web');
    $admin = finProtectorRowsUnder($tree, 'Admin panel');
    $staff = finProtectorRowsUnder($tree, 'Staff panel');

    expect($admin['- / Media']['mark'])->toBe('none')
        ->and($admin['- / Things']['mark'])->toBe('none')
        // Every row of a model carries its mark, on every panel and for every resource of that model.
        ->and($admin['Blog / Posts']['mark'])->toBe('custom')
        ->and($staff['Blog / Posts']['mark'])->toBe('custom')
        ->and($staff['- / Posts']['mark'])->toBe('custom')
        ->and($staff['- / Orders'])->not->toHaveKey('mark')
        // A page, a widget and a custom permission have no policy to read. The page and the widget are open to everyone, and a mark of their own says so: the widget's stands under its box in the row of its resource.
        ->and($admin['Reporting / Reports']['mark'])->toBe('unenforced')
        ->and($admin['Blog / Posts']['notes'])->toBe([$admin['Blog / Posts']['widgets']['from'] => ['mark' => 'unenforced']])
        ->and($tree['labels'][$admin['Blog / Posts']['boxes'][$admin['Blog / Posts']['widgets']['from']][1]])->toBe('Post statistics')
        ->and($admin['- / Export media'])->not->toHaveKey('mark');
});

it('says no policy in other words on the rows of a panel with strict authorization, and only there', function (): void {
    Filament::getPanel('staff')->strictAuthorization();
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for('web');

    expect(finProtectorRowsUnder($tree, 'Staff panel')['- / Orders']['mark'])->toBe('none-strict')
        ->and(finProtectorRowsUnder($tree, 'Staff panel')['Blog / Posts']['mark'])->toBe('none-strict')
        // The same model on a panel that is not strict, on the same page.
        ->and(finProtectorRowsUnder($tree, 'Admin panel')['Blog / Posts']['mark'])->toBe('none')
        ->and(__('fin-protector::editor.marks.none-strict.text'))->not->toBe(__('fin-protector::editor.marks.none.text'))
        ->and(__('fin-protector::editor.marks.none-strict.text'))->toContain('strict authorization')
        // Without strict authorization the sentence says what holds whether or not the host answers in a Gate::before callback, and nothing about who can do what.
        ->and(__('fin-protector::editor.marks.none.text'))->toBe('The model has no policy, so these boxes decide nothing yet.');
});

it('lists what a custom policy leaves open by reason, its class first and its before() last, and only when asked for the detail', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);
    FinProtector::forget();

    $plain = app(PermissionTree::class)->for('web');
    $detailed = app(PermissionTree::class)->for('web', [], true);
    $row = finProtectorRowsUnder($detailed, 'Admin panel')['Blog / Posts'];

    expect($plain['details'])->toBe([])
        ->and(json_encode($plain, JSON_THROW_ON_ERROR))->not->toContain('NamesSomePostKeys')
        // Not asked for the detail, the row does not say that it has one.
        ->and(finProtectorRowsUnder($plain, 'Admin panel')['Blog / Posts'])->not->toHaveKey('detail')
        ->and($detailed['details'][$row['detail']])->toBe([
            NamesSomePostKeys::class,
            'No policy method for: Restore, Restore selected, Force delete, Force delete selected, Publish post',
            'The policy method does not check this permission: Create, Delete',
            'The policy has a before() method, which can answer first.',
        ])
        // A model with no policy has nothing to list.
        ->and(finProtectorRowsUnder($detailed, 'Admin panel')['- / Media'])->not->toHaveKey('detail');
});

it('sends a custom row its mark and nothing else of its policy when no detail is asked for, whatever the policy leaves open', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);
    Gate::policy(Order::class, NamesSomePostKeys::class);
    FinProtector::forget();

    $plain = app(PermissionTree::class)->for('web');
    $detailed = app(PermissionTree::class)->for('web', [], true);
    $posts = finProtectorRowsUnder($detailed, 'Admin panel')['Blog / Posts'];
    $orders = finProtectorRowsUnder($detailed, 'Staff panel')['- / Orders'];
    $ofThePolicy = fn (array $row): array => array_intersect_key($row, ['mark' => true, 'detail' => true]);

    // The two rows are custom, and their policies leave different things open: asked for, the detail says so.
    expect($detailed['details'][$posts['detail']])->not->toBe($detailed['details'][$orders['detail']])
        // Not asked for, both carry the mark and nothing that tells one from the other.
        ->and($ofThePolicy(finProtectorRowsUnder($plain, 'Admin panel')['Blog / Posts']))->toBe(['mark' => 'custom'])
        ->and($ofThePolicy(finProtectorRowsUnder($plain, 'Staff panel')['- / Orders']))->toBe(['mark' => 'custom'])
        ->and(json_encode($plain['sections'], JSON_THROW_ON_ERROR))->not->toContain('"detail"');
});

it('hands the detail to the page only with debug on: a leak check on the tree the package embeds, read from the page as it is sent', function (bool $debug): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);
    FinProtector::forget();
    config()->set('app.debug', $debug);
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.com']));
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $page = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()]);
    $details = $page->instance()->form->getFlatFields()['permissions']->getTree()['details'];

    expect($details !== [])->toBe($debug)
        ->and(str_contains($page->html(), 'NamesSomePostKeys'))->toBe($debug);
})->with([true, false]);

it('says under a row which other panels draw its boxes, and names the abilities when only some of them are drawn there', function (): void {
    $tree = app(PermissionTree::class)->for('web');
    $admin = finProtectorRowsUnder($tree, 'Admin panel');
    $staff = finProtectorRowsUnder($tree, 'Staff panel');

    // The box of the resource's widget is among them.
    expect($admin['Blog / Posts']['shared'])->toBe(['Shared with the Staff panel'])
        ->and($tree['labels'][$admin['Blog / Posts']['boxes'][$admin['Blog / Posts']['widgets']['from']][1]])->toBe('Post statistics')
        ->and($admin['Dashboard / Revenue chart'])->not->toHaveKey('shared')
        // The package's own Roles row and the test form's: five boxes of six are one permission each.
        ->and($admin['- / Roles']['shared'])->toBe(['List, View, Create, Edit and Delete are shared with the Roles panel'])
        ->and(finProtectorRowsUnder($tree, 'Roles panel')['- / Roles']['shared'])->toBe(['List, View, Create, Edit and Delete are shared with the Admin panel'])
        ->and($admin['- / Media'])->not->toHaveKey('shared')
        ->and($admin['- / Export media'])->not->toHaveKey('shared');
});

it('names the row of the same panel that draws a box too, with the abilities when only some are meant, and by its class when both rows have one label', function (): void {
    $staff = finProtectorRowsUnder(app(PermissionTree::class)->for('web'), 'Staff panel');

    // Two resources of one model on the staff panel, both labelled Posts, in two groups.
    expect($staff['- / Posts']['shared'])->toBe([
        'List and View are shared with the Admin panel',
        'The same permission as Posts ('.PostResource::class.'): List, View',
    ])->and($staff['Blog / Posts']['shared'])->toBe([
        'Shared with the Admin panel',
        'The same permission as Posts ('.PostReviewResource::class.'): List, View',
    ]);

    config()->set('fin-protector.overrides', [PostResource::class => ['keys' => ['view' => 'thing.view']]]);
    FinProtector::forget();

    $admin = finProtectorRowsUnder(app(PermissionTree::class)->for('web'), 'Admin panel');

    // Two labels, so the label alone names the other row.
    expect($admin['- / Things']['shared'])->toBe(['View is shared with the Staff panel', 'The same permission as Posts: View'])
        ->and($admin['Blog / Posts']['shared'])->toBe(['Shared with the Staff panel', 'The same permission as Things: View']);
});

it('says the same permission with no abilities when every box of the row is the other row\'s too', function (): void {
    // Without the widget of Posts, whose box stands in that row and is not in the other one.
    config()->set('fin-protector.exclude', [PostStats::class]);
    config()->set('fin-protector.overrides', [ThingResource::class => ['only' => ['view']], PostResource::class => ['only' => ['view'], 'keys' => ['view' => 'thing.view']]]);
    FinProtector::forget();

    $admin = finProtectorRowsUnder(app(PermissionTree::class)->for('web'), 'Admin panel');

    expect($admin['- / Things']['shared'])->toBe(['Shared with the Staff panel', 'The same permission as Posts'])
        ->and($admin['Blog / Posts']['shared'])->toBe(['Shared with the Staff panel', 'The same permission as Things']);
});

it('leaves a box nobody can tick out of every such line', function (): void {
    // One key spatie cannot use, built by a row of the admin panel and by one of the staff panel.
    config()->set('fin-protector.overrides', [
        ThingResource::class => ['keys' => ['view' => 'bad|key']],
        OrderResource::class => ['keys' => ['view' => 'bad|key']],
    ]);
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for('web');

    expect(finProtectorRowsUnder($tree, 'Admin panel')['- / Things'])->not->toHaveKey('shared')
        ->and(finProtectorRowsUnder($tree, 'Staff panel')['- / Orders'])->not->toHaveKey('shared');
});

it('flags two rows that stand under one label in one group, and sends the class name with every row that has one', function (): void {
    config()->set('fin-protector.overrides', [OrderResource::class => ['label' => 'Posts']]);
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for('web');
    $staff = finProtectorRowsUnder($tree, 'Staff panel');
    $admin = finProtectorRowsUnder($tree, 'Admin panel');

    expect($staff['- / Posts']['twin'])->toBeTrue()
        ->and($staff['- / Posts (2)']['twin'])->toBeTrue()
        ->and([$staff['- / Posts']['class'], $staff['- / Posts (2)']['class']])->toEqualCanonicalizing([OrderResource::class, PostReviewResource::class])
        // The same label in another group of the panel is no twin: the group tells the two apart.
        ->and($staff['Blog / Posts'])->not->toHaveKey('twin')
        ->and($staff['Blog / Posts']['class'])->toBe(PostResource::class)
        ->and($admin['- / Media'])->not->toHaveKey('twin')
        // A custom permission has no class.
        ->and($admin['- / Export media'])->not->toHaveKey('class')
        ->and($admin['- / Export media'])->not->toHaveKey('twin');
});

it('sends a row\'s description when it has one, for a custom permission and for a class alike', function (): void {
    config()->set('fin-protector.overrides', [ThingResource::class => ['description' => 'What the archive keeps']]);
    FinProtector::forget();

    $admin = finProtectorRowsUnder(app(PermissionTree::class)->for('web'), 'Admin panel');

    expect($admin['Media / Purge the media library']['description'])->toBe('Deletes every file')
        ->and($admin['- / Things']['description'])->toBe('What the archive keeps')
        ->and($admin['- / Media'])->not->toHaveKey('description')
        ->and($admin['- / Export media'])->not->toHaveKey('description');
});

<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Editor\CollisionLines;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\CallbackPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * The sentence a collision's entry makes, as the notice prints it.
 *
 * @param  array{line: string, count: int, parameters: array<string, string>}  $entry
 */
function finProtectorSentence(array $entry): string
{
    return trans_choice($entry['line'], $entry['count'], $entry['parameters']);
}

/**
 * The line about the fix of a collision's entry, as the notice for
 * developers prints it.
 *
 * @param  array{fix: string, parameters: array<string, string>}  $entry
 */
function finProtectorFix(array $entry): string
{
    return __($entry['fix'], $entry['parameters']);
}

it('says of two rows with one key that they are one permission, and that ticking one ticks the other', function (): void {
    config()->set('fin-protector.overrides', [RevenueChart::class => ['key' => 'reports', 'label' => 'Reports']]);

    $lines = app(CollisionLines::class)->all();

    expect($lines)->toBe([[
        'line' => 'fin-protector::editor.collisions.same_key',
        'count' => 2,
        'parameters' => ['key' => 'reports.view', 'names' => 'Reports (page) and Reports (widget)'],
        'sources' => [Reports::class, RevenueChart::class],
        'fix' => 'fin-protector::editor.collisions.fix.same_key',
    ]])
        ->and(finProtectorSentence($lines[0]))->toBe('Reports (page) and Reports (widget) are one permission, reports.view. Ticking one ticks the other.');
});

it('says of a custom permission that a class also builds that a role holding it holds both, since it has one box', function (array $custom, array $plugins, int $count, string $names, array $sources, string $sentence): void {
    config()->set('fin-protector.custom', $custom);
    Filament::getPanel('staff')->plugins(array_map(fn (string $id): CallbackPlugin => new CallbackPlugin($id, fn (): array => ['post.publish' => []]), $plugins));

    $lines = app(CollisionLines::class)->all();

    expect($lines)->toBe([[
        'line' => 'fin-protector::editor.collisions.same_key_custom',
        'count' => $count,
        'parameters' => ['key' => 'post.publish', 'names' => $names],
        'sources' => $sources,
        'fix' => 'fin-protector::editor.collisions.fix.same_key',
    ]])
        ->and(finProtectorSentence($lines[0]))->toBe($sentence);
})->with([
    'the config' => [
        ['post.publish' => ['label' => 'Publish everything']],
        [],
        2,
        'Posts and a custom permission in the config',
        [PostResource::class, 'config'],
        'Posts and a custom permission in the config are one permission, post.publish. A role that holds it holds both.',
    ],
    'two plugins' => [
        [],
        ['newsroom', 'press'],
        3,
        'Posts, a custom permission of the newsroom plugin and a custom permission of the press plugin',
        [PostResource::class, 'plugin:newsroom', 'plugin:press'],
        'Posts, a custom permission of the newsroom plugin and a custom permission of the press plugin are one permission, post.publish. A role that holds it holds all of them.',
    ],
]);

it('names a model that two resources share by the label of the first of them', function (): void {
    // Posts and post reviews are two rows on one model, and a collision knows them by that model.
    config()->set('fin-protector.overrides', [PostReviewResource::class => ['label' => 'Post reviews']]);
    config()->set('fin-protector.custom', ['post.view' => []]);

    $lines = app(CollisionLines::class)->all();

    expect(finProtectorEntry(PostResource::class, 'admin')->label)->toBe('Posts')
        ->and(finProtectorEntry(PostReviewResource::class, 'staff')->label)->toBe('Post reviews')
        ->and($lines)->toHaveCount(1)
        ->and($lines[0]['sources'])->toBe([PostResource::class, PostReviewResource::class, 'config'])
        ->and(finProtectorSentence($lines[0]))->toBe('Posts and a custom permission in the config are one permission, post.view. A role that holds it holds both.');
});

it('says of two keys that differ only by case where they are one permission', function (): void {
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => 'Thing.ViewAny']]]);

    $lines = app(CollisionLines::class)->all();

    expect($lines)->toBe([[
        'line' => 'fin-protector::editor.collisions.case_only',
        'count' => 2,
        'parameters' => ['keys' => 'thing.viewAny and Thing.ViewAny'],
        'sources' => [ThingResource::class],
        'fix' => 'fin-protector::editor.collisions.fix.case_only',
    ]])
        ->and(finProtectorSentence($lines[0]))->toBe('thing.viewAny and Thing.ViewAny differ only in upper and lower case. A database that compares names without case keeps them as one permission, and there ticking either box gives it.')
        ->and(finProtectorFix($lines[0]))->toBe('thing.viewAny and Thing.ViewAny: pin one spelling on both, or another key on one of them.');
});

it('says of a key that is an ability\'s name whose check it passes, on which models', function (array $custom, int $count, array $parameters, string $sentence): void {
    config()->set('fin-protector.custom', $custom);

    $lines = app(CollisionLines::class)->all();

    expect($lines)->toHaveCount(1)
        ->and($lines[0]['line'])->toBe('fin-protector::editor.collisions.ability_name')
        ->and($lines[0]['count'])->toBe($count)
        ->and($lines[0]['parameters'])->toBe($parameters)
        ->and($lines[0]['sources'])->toBe(['config'])
        ->and($lines[0]['fix'])->toBe('fin-protector::editor.collisions.fix.ability_name')
        ->and(finProtectorSentence($lines[0]))->toBe($sentence)
        ->and(finProtectorFix($lines[0]))->toBe($parameters['key'].': give the permission a key that isn\'t the name of an ability, so it answers no policy check.');
})->with([
    'an ability several models offer' => [
        ['view' => []],
        6,
        ['key' => 'view', 'ability' => 'View', 'models' => 'Posts, Media, Things, Orders, Roles and Order Items'],
        'Whoever holds view passes the View check on Posts, Media, Things, Orders, Roles and Order Items, whatever their policies say.',
    ],
    'an ability one model offers' => [
        ['publish' => []],
        1,
        ['key' => 'publish', 'ability' => 'Publish post', 'models' => 'Posts'],
        'Whoever holds publish passes the Publish post check on Posts, whatever its policy says.',
    ],
    'an ability no resource offers' => [
        ['replicate' => []],
        0,
        ['key' => 'replicate', 'ability' => 'Replicate', 'models' => ''],
        'Whoever holds replicate passes every Replicate check, whatever a policy says.',
    ],
]);

it('prints the sentence in the notice with debug on or off, and how to fix it only with debug on', function (bool $debug): void {
    RoleFormResource::$configureField = null;
    config()->set('app.debug', $debug);
    config()->set('fin-protector.overrides', [RevenueChart::class => ['key' => 'reports', 'label' => 'Reports']]);
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.com']));

    $page = Livewire::test(EditRoleForm::class, ['record' => Role::create(['name' => 'editor', 'guard_name' => 'web'])->getKey()])
        ->assertSeeHtml('data-fin-protector-notice="collisions"')
        ->assertSee('1 permission is claimed more than once')
        ->assertSee('Reports (page) and Reports (widget) are one permission, reports.view. Ticking one ticks the other.')
        ->assertSee(Reports::class)
        ->assertSee(RevenueChart::class);

    $heading = 'How to fix a permission that is claimed more than once';
    $fix = 'reports.view: pin a key of its own on one of them, with key: or keys: in its attribute or under overrides in the config.';

    $debug
        ? $page->assertSeeInOrder([$heading, $fix])->assertSee('(shown because debug is on)')
        : $page->assertDontSee($heading)->assertDontSee($fix)->assertDontSee('(shown because debug is on)')->assertDontSeeHtml('data-fin-protector-notice="findings"');
})->with([true, false]);

it('shows no notice about collisions when there are none', function (): void {
    RoleFormResource::$configureField = null;
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.com']));

    Livewire::test(EditRoleForm::class, ['record' => Role::create(['name' => 'editor', 'guard_name' => 'web'])->getKey()])
        ->assertDontSeeHtml('data-fin-protector-notice="collisions"');
});

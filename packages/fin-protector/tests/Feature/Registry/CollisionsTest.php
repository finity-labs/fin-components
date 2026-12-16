<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\Collision;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\AcmePlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Models\Media;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\Pages\GeneralSettings;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\MissingModel;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports as ReportsPage;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\CallbackPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\Reports as ReportsWidget;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;
use Spatie\Permission\Models\Role;

it('reports no collision for the standing panels', function (): void {
    expect(FinProtector::collisions())->toBe([]);

    foreach (FinProtector::entities() as $entry) {
        expect($entry->collisions)->toBe([])
            ->and($entry->abilityNameCollisions)->toBe([]);
    }
});

it('reports two different sources with one key, keeps both and tells each about the other', function (): void {
    Filament::getPanel('admin')->widgets([ReportsWidget::class]);

    expect(FinProtector::collisions())->toEqual([new Collision(CollisionType::SameKey, ['reports.view'], [ReportsPage::class, ReportsWidget::class])])
        ->and(finProtectorEntry(ReportsPage::class, 'admin')->keys)->toBe(['view' => 'reports.view'])
        ->and(finProtectorEntry(ReportsWidget::class, 'admin')->keys)->toBe(['view' => 'reports.view'])
        ->and(finProtectorEntry(ReportsPage::class, 'admin')->collisions)->toBe(['view' => [ReportsWidget::class]])
        ->and(finProtectorEntry(ReportsWidget::class, 'admin')->collisions)->toBe(['view' => [ReportsPage::class]])
        ->and(FinProtector::find('reports.view')->sources)->toBe([ReportsPage::class, ReportsWidget::class])
        ->and(FinProtector::find('reports.view')->collidesWith)->toBe([ReportsWidget::class, ReportsPage::class]);
});

it('does not call it a collision when two resources share a model, or one class is on two panels', function (): void {
    expect(FinProtector::find('post.view')->sources)->toBe([PostResource::class, PostReviewResource::class])
        ->and(FinProtector::find('post.view')->panels)->toBe(['admin', 'staff'])
        ->and(FinProtector::find('post.view')->collidesWith)->toBe([]);
});

it('does not call it a collision when one plugin offers a key on two panels, and does when two plugins offer it', function (): void {
    Filament::getPanel('staff')->plugins([AcmePlugin::make()->export(false)]);

    expect(FinProtector::collisions())->toBe([])
        ->and(FinProtector::find('acme.purge')->panels)->toBe(['admin', 'staff']);

    Filament::getPanel('staff')->plugins([new CallbackPlugin('second', fn (): array => ['acme.purge' => []])]);
    FinProtector::forget();

    expect(FinProtector::collisions())->toEqual([new Collision(CollisionType::SameKey, ['acme.purge'], ['plugin:acme', 'plugin:second'])])
        ->and(FinProtector::find('acme.purge')->collidesWith)->toBe(['plugin:acme', 'plugin:second']);
});

it('does not call it a collision when the host relabels a plugin\'s key in the config', function (): void {
    config()->set('fin-protector.custom', ['acme.purge' => ['label' => 'Empty the library']]);

    expect(FinProtector::collisions())->toBe([])
        ->and(FinProtector::find('acme.purge')->label)->toBe('Empty the library')
        ->and(FinProtector::find('acme.purge')->sources)->toBe(['plugin:acme']);
});

it('reports a custom key that an entry also builds', function (): void {
    config()->set('fin-protector.custom', ['order.view' => ['label' => 'See orders']]);

    expect(FinProtector::collisions())->toEqual([new Collision(CollisionType::SameKey, ['order.view'], [Order::class, 'config'])])
        ->and(finProtectorEntry(OrderResource::class, 'staff')->collisions)->toBe(['view' => ['config']])
        ->and(FinProtector::find('order.view')->ability)->toBe('view')
        ->and(FinProtector::find('order.view')->sources)->toBe([OrderResource::class, 'config']);
});

it('keeps the entry\'s label, group and description on a custom key that the entry also builds', function (): void {
    config()->set('fin-protector.overrides', [PostResource::class => ['description' => 'Articles']]);
    config()->set('fin-protector.custom', ['post.view' => ['label' => 'See posts', 'group' => 'Custom group', 'description' => 'Custom text']]);

    $permission = FinProtector::find('post.view');
    $entry = finProtectorEntry(PostResource::class, 'admin');

    expect($permission->sources)->toBe([PostResource::class, PostReviewResource::class, 'config'])
        ->and($permission->label)->toBe($entry->abilityLabels['view'])
        ->and($permission->label)->not->toBe('See posts')
        ->and($permission->entityLabel)->toBe($entry->label)
        ->and($permission->group)->toBe('Blog')
        ->and($permission->description)->toBe('Articles');
});

it('names every claimant on the permission of a custom key that an entry also builds, and the other one on the entry', function (): void {
    config()->set('fin-protector.custom', ['order.view' => ['label' => 'See orders']]);

    expect(FinProtector::find('order.view')->collidesWith)->toBe([Order::class, 'config'])
        ->and(finProtectorEntry(OrderResource::class, 'staff')->collisions)->toBe(['view' => ['config']])
        ->and(FinProtector::find('order.viewAny')->collidesWith)->toBe([]);
});

it('reports keys that differ only by case', function (): void {
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => 'Order.View']]]);

    expect(FinProtector::collisions())->toEqual([new Collision(CollisionType::CaseOnly, ['Order.View', 'order.view'], [Thing::class, Order::class])])
        ->and(FinProtector::keys())->toContain('Order.View')
        ->and(FinProtector::keys())->toContain('order.view')
        ->and(finProtectorEntry(ThingResource::class, 'admin')->collisions)->toBe(['view' => [Order::class]])
        ->and(finProtectorEntry(OrderResource::class, 'staff')->collisions)->toBe(['view' => [Thing::class]]);
});

it('flags two keys of one class that differ only by case on its row and on both permissions, with the class as its own other side', function (): void {
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['viewAny' => 'Thing.View']]]);

    expect(FinProtector::collisions())->toEqual([new Collision(CollisionType::CaseOnly, ['Thing.View', 'thing.view'], [Thing::class])])
        ->and(finProtectorEntry(ThingResource::class, 'admin')->collisions)->toBe(['viewAny' => [Thing::class], 'view' => [Thing::class]])
        ->and(FinProtector::find('Thing.View')->collidesWith)->toBe([Thing::class])
        ->and(FinProtector::find('thing.view')->collidesWith)->toBe([Thing::class])
        ->and(FinProtector::find('thing.update')->collidesWith)->toBe([]);
});

it('reports a key that is also the name of an ability and flags both sides, each naming the other', function (): void {
    config()->set('fin-protector.custom', ['publish' => ['label' => 'Publish anything'], 'reorder' => []]);

    [$publish, $reorder] = FinProtector::collisions();

    expect([$publish, $reorder])->toEqual([
        new Collision(CollisionType::AbilityName, ['publish'], ['config'], [Post::class]),
        new Collision(CollisionType::AbilityName, ['reorder'], ['config']),
    ])
        ->and(FinProtector::collisions())->toHaveCount(2)
        // The side that claims the key is flagged and names the model whose check it answers.
        ->and(FinProtector::find('publish')->abilityNameCollisions)->toBe([$publish])
        ->and(FinProtector::find('publish')->abilityNameCollisions[0]->models)->toBe([Post::class])
        // The model's side is flagged on its row, at that ability, and on its own permission. Both name who claims the key.
        ->and(finProtectorEntry(PostResource::class, 'admin')->abilityNameCollisions)->toBe(['publish' => [$publish]])
        ->and(finProtectorEntry(PostResource::class, 'admin')->abilityNameCollisions['publish'][0]->sources)->toBe(['config'])
        ->and(FinProtector::find('post.publish')->abilityNameCollisions)->toBe([$publish])
        ->and(FinProtector::find('post.publish')->abilityNameCollisions[0]->sources)->toBe(['config'])
        // A name no resource offers is flagged on its own permission, with no model to name.
        ->and(FinProtector::find('reorder')->abilityNameCollisions)->toBe([$reorder])
        // Another resource on the same model that doesn't offer the ability is no side of it.
        ->and(finProtectorEntry(PostReviewResource::class, 'staff')->abilityNameCollisions)->toBe([])
        // These are two permissions, so the fields that link the claims on one stay empty.
        ->and(FinProtector::find('publish')->collidesWith)->toBe([])
        ->and(FinProtector::find('post.publish')->collidesWith)->toBe([])
        ->and(finProtectorEntry(PostResource::class, 'admin')->collisions)->toBe([]);
});

it('keeps apart who claims a key that is an ability\'s name and the models whose check it answers', function (): void {
    Filament::getPanel('staff')->plugins([new CallbackPlugin('second', fn (): array => ['view' => []])]);
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['viewAny' => 'publish']]]);

    [$publish, $view] = FinProtector::collisions();

    // A resource's exact key: the claimant is its model, and the check it answers is Post's.
    expect([$publish->type, $publish->keys, $publish->sources, $publish->models])
        ->toBe([CollisionType::AbilityName, ['publish'], [Thing::class], [Post::class]])
        // A plugin's key: every model with a view ability, and no page or widget, which have no model.
        ->and([$view->type, $view->keys, $view->sources, $view->models])
        ->toBe([CollisionType::AbilityName, ['view'], ['plugin:second'], [Post::class, Role::class, Media::class, Thing::class, Order::class]])
        ->and(FinProtector::collisions())->toHaveCount(2)
        // One row can be on both sides: Thing's viewAny claims publish, and its view is a check the plugin's key answers.
        ->and(finProtectorEntry(ThingResource::class, 'admin')->abilityNameCollisions)->toBe(['viewAny' => [$publish], 'view' => [$view]])
        ->and(FinProtector::find('publish')->abilityNameCollisions)->toBe([$publish])
        ->and(FinProtector::find('view')->abilityNameCollisions)->toBe([$view])
        ->and(FinProtector::find('thing.view')->abilityNameCollisions)->toBe([$view])
        // A page has a view ability and no model: it is not listed and not flagged.
        ->and(finProtectorEntry(ReportsPage::class, 'admin')->keys)->toBe(['view' => 'reports.view'])
        ->and(finProtectorEntry(ReportsPage::class, 'admin')->abilityNameCollisions)->toBe([])
        ->and(FinProtector::find('view')->collidesWith)->toBe([])
        // The other two kinds name no model.
        ->and((new Collision(CollisionType::SameKey, ['a'], ['b', 'c']))->models)->toBe([]);
});

it('does not call it a collision when a key is named like an ability only a page or a widget offers', function (): void {
    config()->set('fin-protector.overrides', [RevenueChart::class => ['add' => ['refresh']]]);
    config()->set('fin-protector.custom', ['save' => [], 'refresh' => [], 'publish' => []]);

    $settings = finProtectorEntry(GeneralSettings::class, 'admin');
    $chart = finProtectorEntry(RevenueChart::class, 'admin');
    $collisions = FinProtector::collisions();

    // A page offers save and a widget offers refresh. Neither has a model, so no policy is asked about either name.
    expect($settings->keys)->toBe(['view' => 'general-settings.view', 'save' => 'general-settings.save'])
        ->and($chart->keys)->toBe(['view' => 'revenue-chart.view', 'refresh' => 'revenue-chart.refresh'])
        // Outside the twelve, only an ability a resource with a model offers is a name to collide with.
        ->and($collisions)->toEqual([new Collision(CollisionType::AbilityName, ['publish'], ['config'], [Post::class])])
        ->and(FinProtector::find('save')->abilityNameCollisions)->toBe([])
        ->and(FinProtector::find('refresh')->abilityNameCollisions)->toBe([])
        ->and(FinProtector::find('publish')->abilityNameCollisions)->toBe($collisions)
        // The page's row and the widget's, and the permission each builds for that ability, are no side of anything.
        ->and($settings->abilityNameCollisions)->toBe([])
        ->and($chart->abilityNameCollisions)->toBe([])
        ->and(FinProtector::find('general-settings.save')->abilityNameCollisions)->toBe([])
        ->and(FinProtector::find('revenue-chart.refresh')->abilityNameCollisions)->toBe([])
        ->and(FinProtector::find('save')->collidesWith)->toBe([])
        ->and(FinProtector::find('refresh')->collidesWith)->toBe([]);
});

it('does not call it a collision when a key is named like an ability of a resource whose model was not found', function (): void {
    Filament::getPanel('staff')->resources([MissingModel::class]);
    config()->set('fin-protector.overrides', [MissingModel::class => ['add' => ['haunt']]]);
    config()->set('fin-protector.custom', ['haunt' => []]);

    $ghosts = finProtectorEntry(MissingModel::class, 'staff');

    // The resource has no model, so no policy is asked about the name.
    expect($ghosts->entity->model)->toBeNull()
        ->and($ghosts->keys['haunt'])->toBe('fixtures.declarations.missing-model.haunt')
        ->and(FinProtector::collisions())->toBe([])
        ->and(FinProtector::find('haunt')->abilityNameCollisions)->toBe([])
        ->and($ghosts->abilityNameCollisions)->toBe([]);
});

it('records a key spatie cannot use safely, and still lists it', function (): void {
    config()->set('fin-protector.custom', ['reports.*' => [], 'a,b' => [], 'a|b' => [], str_repeat('k', 256) => []]);
    config()->set('fin-protector.overrides', [MediaResource::class => ['keys' => ['view' => 'media.*']]]);

    expect(finProtectorRegistryFindings('reports.*'))->toBe([[FindingType::UnsafeKey, ['reason' => 'character', 'character' => '*', 'sources' => ['config']], null]])
        ->and(finProtectorRegistryFindings('a,b'))->toBe([[FindingType::UnsafeKey, ['reason' => 'character', 'character' => ',', 'sources' => ['config']], null]])
        ->and(finProtectorRegistryFindings('a|b'))->toBe([[FindingType::UnsafeKey, ['reason' => 'character', 'character' => '|', 'sources' => ['config']], null]])
        ->and(finProtectorRegistryFindings(str_repeat('k', 256)))->toBe([[FindingType::UnsafeKey, ['reason' => 'length', 'limit' => 255, 'sources' => ['config']], null]])
        ->and(finProtectorRegistryFindings('media.*'))->toBe([[FindingType::UnsafeKey, ['reason' => 'character', 'character' => '*', 'sources' => [Media::class]], null]])
        ->and(FinProtector::keys())->toContain('reports.*')
        ->and(FinProtector::keys())->toContain('media.*');
});

it('refuses a key made only of digits wherever it came from, records it and builds the rest', function (): void {
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => '123', 'create' => '007', 'update' => '-5']]]);

    expect(finProtectorEntry(ThingResource::class, 'admin')->keys)->toBe(['viewAny' => 'thing.viewAny', 'delete' => 'thing.delete', 'deleteAny' => 'thing.deleteAny'])
        ->and(finProtectorRegistryFindings(ThingResource::class))->toBe([
            [FindingType::UnsafeKey, ['reason' => 'digits', 'ability' => 'view', 'key' => '123'], 'admin'],
            [FindingType::UnsafeKey, ['reason' => 'digits', 'ability' => 'create', 'key' => '007'], 'admin'],
            [FindingType::UnsafeKey, ['reason' => 'digits', 'ability' => 'update', 'key' => '-5'], 'admin'],
        ])
        ->and(finProtectorEntry(ThingResource::class, 'admin')->refused)->toBe([
            'view' => ['reason' => 'digits', 'label' => 'View', 'key' => '123'],
            'create' => ['reason' => 'digits', 'label' => 'Create', 'key' => '007'],
            'update' => ['reason' => 'digits', 'label' => 'Edit', 'key' => '-5'],
        ])
        ->and(array_keys(finProtectorEntry(ThingResource::class, 'admin')->abilityLabels))->toBe(['viewAny', 'delete', 'deleteAny'])
        ->and(FinProtector::find('123'))->toBeNull()
        ->and(FinProtector::find('007'))->toBeNull();
});

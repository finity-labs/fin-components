<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Data\PolicyReport;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Enums\PolicyGap;
use FinityLabs\FinProtector\Enums\PolicyState;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesEveryOrderKey;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesSomePostKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\UnbuildablePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use Illuminate\Support\Facades\Gate;

it('gives a resource\'s entry what its model\'s policy covers, and the state to each of its permissions', function (): void {
    Gate::policy(Order::class, NamesEveryOrderKey::class);

    expect(finProtectorEntry(ThingResource::class, 'admin')->policy)->toEqual(new PolicyReport(PolicyState::None))
        ->and(FinProtector::find('thing.view')->policyState)->toBe(PolicyState::None)
        ->and(finProtectorEntry(OrderResource::class, 'staff')->policy)->toEqual(new PolicyReport(PolicyState::Policy, NamesEveryOrderKey::class))
        ->and(FinProtector::find('order.view')->policyState)->toBe(PolicyState::Policy);
});

it('reads a policy as custom when one offered ability is not covered, with the reason for each', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);

    $policy = finProtectorEntry(PostResource::class, 'admin')->policy;

    expect($policy->state)->toBe(PolicyState::Custom)
        ->and($policy->policy)->toBe(NamesSomePostKeys::class)
        ->and($policy->hasBefore)->toBeTrue()
        ->and($policy->gaps)->toBe([
            'create' => PolicyGap::KeyNotNamed,
            'delete' => PolicyGap::KeyNotNamed,
            'restore' => PolicyGap::MissingMethod,
            'restoreAny' => PolicyGap::MissingMethod,
            'forceDelete' => PolicyGap::MissingMethod,
            'forceDeleteAny' => PolicyGap::MissingMethod,
            'publish' => PolicyGap::MissingMethod,
        ])
        ->and(FinProtector::find('post.view')->policyState)->toBe(PolicyState::Custom);
});

it('judges each resource by the abilities it offers itself', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);

    $reviews = finProtectorEntry(PostReviewResource::class, 'staff')->policy;

    expect($reviews->state)->toBe(PolicyState::Custom)
        ->and($reviews->gaps)->toBe(['approve' => PolicyGap::MissingMethod]);

    config()->set('fin-protector.overrides', [PostReviewResource::class => ['except' => ['approve']]]);
    FinProtector::forget();

    expect(finProtectorEntry(PostReviewResource::class, 'staff')->policy->state)->toBe(PolicyState::Policy);
});

it('looks for the key the entry ends up with, an exact one included', function (): void {
    Gate::policy(Order::class, NamesEveryOrderKey::class);
    config()->set('fin-protector.overrides', [OrderResource::class => ['keys' => ['view' => 'ViewAny:Order']]]);

    expect(finProtectorEntry(OrderResource::class, 'staff')->policy->gaps)->toBe(['view' => PolicyGap::KeyNotNamed]);
});

it('gives a resource no policy report when its model\'s policy cannot be built, and records it', function (): void {
    Gate::policy(Order::class, UnbuildablePolicy::class);

    $orders = finProtectorEntry(OrderResource::class, 'staff');

    expect($orders->policy)->toBeNull()
        ->and($orders->keys['view'])->toBe('order.view')
        ->and(FinProtector::find('order.view')->policyState)->toBeNull()
        ->and(finProtectorEntry(ThingResource::class, 'admin')->policy)->toEqual(new PolicyReport(PolicyState::None))
        ->and(finProtectorRegistryFindings(OrderResource::class))->toBe([
            [FindingType::ClassFailed, ['method' => 'policy', 'message' => 'policy cannot be built'], 'staff'],
        ]);
});

it('gives a page, a widget and a custom permission no policy state', function (): void {
    expect(finProtectorEntry(Reports::class, 'admin')->policy)->toBeNull()
        ->and(finProtectorEntry(PostStats::class, 'admin')->policy)->toBeNull()
        ->and(FinProtector::find('reports.view')->policyState)->toBeNull()
        ->and(FinProtector::find('acme.purge')->policyState)->toBeNull();
});

it('reads no policy for the standing panels unless a test registers one', function (): void {
    foreach (FinProtector::entities() as $entry) {
        expect($entry->policy?->state ?? PolicyState::None)->toBe(PolicyState::None);
    }
});

it('runs no query and resolves no user', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);
    DB::enableQueryLog();

    FinProtector::entities();

    expect(DB::getQueryLog())->toBe([])
        ->and(auth()->hasUser())->toBeFalse();
});

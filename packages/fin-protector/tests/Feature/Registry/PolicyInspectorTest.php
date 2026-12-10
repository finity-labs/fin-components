<?php

declare(strict_types=1);

use Acme\Audit\Models\Entry;
use Acme\Audit\Policies\EntryPolicy;
use FinityLabs\FinProtector\Data\PolicyReport;
use FinityLabs\FinProtector\Enums\PolicyGap;
use FinityLabs\FinProtector\Enums\PolicyState;
use FinityLabs\FinProtector\Registry\PolicyInspector;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesEveryOrderKey;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesSomePostKeys;
use Illuminate\Support\Facades\Gate;

/**
 * ability => key for one base, the way a resource's keys come out of the
 * shipped template.
 *
 * @param  list<string>  $abilities
 *
 * @return array<string, string>
 */
function finProtectorKeysOn(string $base, array $abilities): array
{
    $keys = [];

    foreach ($abilities as $ability) {
        $keys[$ability] = $base.'.'.$ability;
    }

    return $keys;
}

it('reads a model with no policy as none', function (): void {
    $inspector = new PolicyInspector;

    expect($inspector->inspect(Thing::class, finProtectorKeysOn('thing', ['viewAny', 'view'])))->toEqual(new PolicyReport(PolicyState::None))
        ->and($inspector->inspect(null, ['viewAny' => 'ghost.viewAny']))->toEqual(new PolicyReport(PolicyState::None));
});

it('finds no policy for the standing models by itself', function (): void {
    expect(Gate::getPolicyFor(Post::class))->toBeNull()
        ->and(Gate::getPolicyFor(Order::class))->toBeNull()
        ->and(Gate::getPolicyFor(Thing::class))->toBeNull();
});

it('reads a policy whose every method names its key as a policy', function (): void {
    Gate::policy(Order::class, NamesEveryOrderKey::class);

    $report = (new PolicyInspector)->inspect(Order::class, finProtectorKeysOn('order', ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']));

    expect($report)->toEqual(new PolicyReport(PolicyState::Policy, NamesEveryOrderKey::class));
});

it('reads a policy as custom when one offered ability is not covered, and says why for each', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);

    $report = (new PolicyInspector)->inspect(Post::class, finProtectorKeysOn('post', ['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny', 'publish']));

    expect($report)->toEqual(new PolicyReport(
        state: PolicyState::Custom,
        policy: NamesSomePostKeys::class,
        gaps: [
            'create' => PolicyGap::KeyNotNamed,
            'delete' => PolicyGap::KeyNotNamed,
            'restore' => PolicyGap::MissingMethod,
            'restoreAny' => PolicyGap::MissingMethod,
            'forceDelete' => PolicyGap::MissingMethod,
            'forceDeleteAny' => PolicyGap::MissingMethod,
            'publish' => PolicyGap::MissingMethod,
        ],
        hasBefore: true,
    ));
});

it('judges only the abilities it is asked about', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);

    $inspector = new PolicyInspector;

    expect($inspector->inspect(Post::class, finProtectorKeysOn('post', ['viewAny', 'view', 'update']))->state)->toBe(PolicyState::Policy)
        ->and($inspector->inspect(Post::class, finProtectorKeysOn('post', ['viewAny', 'view', 'approve']))->gaps)->toBe(['approve' => PolicyGap::MissingMethod]);
});

it('looks for the key it is given, whatever its form', function (): void {
    Gate::policy(Order::class, NamesEveryOrderKey::class);

    $keys = [...finProtectorKeysOn('order', ['viewAny', 'update']), 'view' => 'ViewAny:Order'];

    expect((new PolicyInspector)->inspect(Order::class, $keys)->gaps)->toBe(['view' => PolicyGap::KeyNotNamed]);
});

it('uses the policy Laravel resolves, wherever it was registered', function (): void {
    Gate::policy(Thing::class, NamesEveryOrderKey::class);

    $report = (new PolicyInspector)->inspect(Thing::class, finProtectorKeysOn('thing', ['viewAny', 'view', 'create']));

    expect($report->policy)->toBe(NamesEveryOrderKey::class)
        ->and($report->state)->toBe(PolicyState::Custom)
        ->and($report->gaps)->toBe(['viewAny' => PolicyGap::KeyNotNamed, 'view' => PolicyGap::KeyNotNamed, 'create' => PolicyGap::KeyNotNamed]);
});

it('reads a policy that lives in a package', function (): void {
    Gate::policy(Entry::class, EntryPolicy::class);

    $report = (new PolicyInspector)->inspect(Entry::class, finProtectorKeysOn('audit.entry', ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']));

    expect($report->state)->toBe(PolicyState::Custom)
        ->and($report->gaps)->toBe(['deleteAny' => PolicyGap::MissingMethod])
        ->and($report->hasBefore)->toBeFalse();
});

it('counts a method whose source cannot be read as not naming the key', function (): void {
    $policy = eval('return new class { public function view(): bool { return auth()->user()->can("thing.view"); } };');
    Gate::policy(Thing::class, $policy::class);

    expect((new PolicyInspector)->inspect(Thing::class, ['view' => 'thing.view'])->gaps)->toBe(['view' => PolicyGap::KeyNotNamed]);
});

it('runs no query and resolves no user', function (): void {
    Gate::policy(Order::class, NamesEveryOrderKey::class);
    DB::enableQueryLog();

    (new PolicyInspector)->inspect(Order::class, finProtectorKeysOn('order', ['viewAny', 'view']));

    expect(DB::getQueryLog())->toBe([])
        ->and(auth()->hasUser())->toBeFalse();
});

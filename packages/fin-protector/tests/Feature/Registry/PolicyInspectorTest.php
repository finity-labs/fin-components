<?php

declare(strict_types=1);

use Acme\Audit\Models\Entry;
use Acme\Audit\Policies\EntryPolicy;
use FinityLabs\FinProtector\Data\PolicyReport;
use FinityLabs\FinProtector\Enums\PolicyGap;
use FinityLabs\FinProtector\Enums\PolicyState;
use FinityLabs\FinProtector\Policies\RolePolicy;
use FinityLabs\FinProtector\Registry\PolicyInspector;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesEveryOrderKey;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesSomePostKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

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

it('takes the package\'s own role policy at its word, and no class but that one', function (string $policy, PolicyState $state, array $gaps): void {
    Gate::policy(Role::class, $policy);

    $inspector = new PolicyInspector;
    $report = $inspector->inspect(Role::class, ['viewAny' => 'k.viewAny']);

    expect($report->policy)->toBe($policy)
        ->and($report->state)->toBe($state)
        ->and($report->gaps)->toBe($gaps);

    // A method that is not there is a gap under every policy, the package's own included.
    $asked = $inspector->inspect(Role::class, ['viewAny' => 'k.viewAny', 'publish' => 'k.publish']);

    expect($asked->state)->toBe(PolicyState::Custom)
        ->and($asked->gaps)->toBe([...$gaps, 'publish' => PolicyGap::MissingMethod]);
})->with([
    'the package\'s own' => [RolePolicy::class, PolicyState::Policy, []],
    'a host\'s that extends it' => [get_class(new class extends RolePolicy {}), PolicyState::Custom, ['viewAny' => PolicyGap::KeyNotNamed]],
    'a host\'s own' => [OpenRolePolicy::class, PolicyState::Custom, ['viewAny' => PolicyGap::KeyNotNamed]],
]);

it('counts a method whose source cannot be read as not naming the key', function (): void {
    $policy = eval('return new class { public function view(): bool { return auth()->user()->can("thing.view"); } };');
    Gate::policy(Thing::class, $policy::class);

    expect((new PolicyInspector)->inspect(Thing::class, ['view' => 'thing.view'])->gaps)->toBe(['view' => PolicyGap::KeyNotNamed]);
});

/**
 * The policy is written to a file by the test and removed again, as the
 * test of a method's strings does: no fixture declares an ability with a
 * dash.
 */
it('looks for the method Laravel calls for an ability with a dash', function (): void {
    $class = 'DashedPolicy'.bin2hex(random_bytes(4));
    $bare = tempnam(sys_get_temp_dir(), 'policy');
    $file = $bare.'.php';

    try {
        file_put_contents($file, <<<PHP
        <?php
        class {$class} {
            public function markPaid(\$user) { return \$user->can('thing.mark-paid'); }
            public function sendTest(\$user) { return true; }
            public function viewLog(\$user) { return \$user->can('thing.view_log'); }
        }
        PHP);

        require $file;
        Gate::policy(Thing::class, $class);

        $inspector = new PolicyInspector;

        $report = $inspector->inspect(Thing::class, [
            'mark-paid' => 'thing.mark-paid',
            'send-test' => 'thing.send-test',
            'view-audit' => 'thing.view-audit',
            'view_log' => 'thing.view_log',
        ]);

        $alone = $inspector->inspect(Thing::class, ['mark-paid' => 'thing.mark-paid']);
    } finally {
        foreach ([$file, $bare] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    // markPaid is there and names its key. sendTest is there and names none. No method stands for view-audit.
    // view_log has no dash, so Laravel calls view_log and not viewLog: the rule is Laravel's, not camel case for everything.
    expect($report->gaps)->toBe([
        'send-test' => PolicyGap::KeyNotNamed,
        'view-audit' => PolicyGap::MissingMethod,
        'view_log' => PolicyGap::MissingMethod,
    ])->and($report->state)->toBe(PolicyState::Custom)
        ->and($alone->state)->toBe(PolicyState::Policy)
        ->and($alone->gaps)->toBe([]);
});

it('runs no query and resolves no user', function (): void {
    Gate::policy(Order::class, NamesEveryOrderKey::class);
    DB::enableQueryLog();

    (new PolicyInspector)->inspect(Order::class, finProtectorKeysOn('order', ['viewAny', 'view']));

    expect(DB::getQueryLog())->toBe([])
        ->and(auth()->hasUser())->toBeFalse();
});

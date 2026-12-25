<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Generator\UserType;
use FinityLabs\FinProtector\Registry\LabelResolver;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\Gate;

/**
 * The proof that Laravel and Filament can call what the generator writes.
 * Filament reads a policy method it cannot find as "allowed", so a method
 * with the wrong name or the wrong parameters is worse than none.
 *
 * Each test writes the generator's own text into a host tree, has PHP
 * compile it, loads it under a class name used once, registers it, and asks
 * the way a panel asks: through the resource's helpers and through the Gate.
 * With no key held every answer is no, so every method was found and ran;
 * with one key held only that ability's answers are yes, so every method
 * asks for its own key.
 */

/**
 * The generator's text for a policy, written into the tree, compiled, loaded
 * and registered for the model. Returns the text.
 *
 * The registry was read before the file was there, and reading it asks
 * Laravel for the model's policy, so the tree's loader remembers that it did
 * not find the class. It is renewed first, as a new process would have it.
 *
 * @param  array<string, string>  $keys
 */
function finProtectorWrittenPolicy(HostTree $tree, string $name, string $model, string $userClass, array $keys): string
{
    $text = app(PolicyText::class)->newFile($tree->root.$name, $model, $userClass, $keys);

    expect(finProtectorLint($text))->toBe('ok');

    $tree->policy($name, $text);
    $tree->renewLoader();

    expect(class_exists($tree->root.$name))->toBeTrue();

    Gate::policy($model, $tree->root.$name);

    return $text;
}

/**
 * How a user holds a key here, which is the research probe's way: each key
 * is an ability of the Gate, and it is granted while the test has it in
 * $held. No role and no row is needed for that.
 *
 * @param  array<string, string>  $keys
 * @param  ArrayObject<int, string>  $held
 */
function finProtectorKeysHeldIn(array $keys, ArrayObject $held): void
{
    foreach ($keys as $key) {
        Gate::define($key, fn (): bool => in_array($key, $held->getArrayCopy(), true));
    }
}

/**
 * Asks every question with no key held, with each key held alone, and with
 * every key held.
 *
 * @param  array<string, string>  $keys
 * @param  Closure(): array<string, list<bool>>  $ask  the answers by ability
 */
function finProtectorExpectEachMethodAsksItsOwnKey(array $keys, Closure $ask): void
{
    $held = new ArrayObject;

    finProtectorKeysHeldIn($keys, $held);

    expect(array_keys($ask()))->toEqualCanonicalizing(array_keys($keys));

    foreach ($ask() as $ability => $answers) {
        expect($answers)->toBe(array_fill(0, count($answers), false), "{$ability}, with no key held");
    }

    foreach ($keys as $holding => $key) {
        $held->exchangeArray([$key]);

        foreach ($ask() as $ability => $answers) {
            expect($answers)->toBe(array_fill(0, count($answers), $ability === $holding), "{$ability}, with the key of {$holding} held");
        }
    }

    $held->exchangeArray(array_values($keys));

    foreach ($ask() as $ability => $answers) {
        expect($answers)->toBe(array_fill(0, count($answers), true), "{$ability}, with every key held");
    }
}

it('writes a policy that Filament and the Gate can call for all twelve abilities, an added one and one with a dash', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');
    $resource = $tree->resource($model, add: ['restore', 'restoreAny', 'forceDelete', 'forceDeleteAny', 'replicate', 'reorder', 'publish', 'mark-paid']);

    $keys = finProtectorEntry($resource, 'desk')->keys;

    expect(array_keys($keys))->toEqualCanonicalizing([...array_keys(LabelResolver::ABILITIES), 'publish', 'mark-paid'])
        ->and(app(UserType::class)->for(['desk'])['class'])->toBe(BaseUser::class);

    $text = finProtectorWrittenPolicy($tree, 'Policies\\Blog\\PostPolicy', $model, BaseUser::class, $keys);

    expect($text)->toContain("\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n")
        ->and($text)->toContain('public function viewAny(AuthUser $authUser): bool')
        ->and($text)->toContain('public function update(AuthUser $authUser, Post $post): bool')
        ->and($text)->toContain('public function markPaid(AuthUser $authUser, ?Post $post = null): bool')
        ->and($text)->toContain("return \$authUser->can('blog.post.mark-paid');")
        ->and($text)->not->toContain('$user');

    $user = new User(['id' => 1]);
    $record = new $model;

    $this->actingAs($user);

    finProtectorExpectEachMethodAsksItsOwnKey($keys, fn (): array => [
        'viewAny' => [$resource::canViewAny()],
        'create' => [$resource::canCreate()],
        'update' => [$resource::canEdit($record)],
        'delete' => [$resource::canDelete($record)],
        'deleteAny' => [$resource::canDeleteAny()],
        'forceDelete' => [$resource::canForceDelete($record)],
        'forceDeleteAny' => [$resource::canForceDeleteAny()],
        'reorder' => [$resource::canReorder()],
        'replicate' => [$resource::canReplicate($record)],
        'restore' => [$resource::canRestore($record)],
        'restoreAny' => [$resource::canRestoreAny()],
        'view' => [$resource::canView($record)],
        'publish' => [
            $resource::can('publish', $record),
            $resource::can('publish'),
            $user->can('publish', $record),
            $user->can('publish', $model),
        ],
        'mark-paid' => [
            $user->can('mark-paid', $record),
            $user->can('mark-paid', $model),
        ],
    ]);
});

it('writes the user model\'s own policy as view(AuthUser $authUser, User $user), and Filament and the Gate can call it', function (): void {
    $tree = HostTree::make();
    $userClass = $tree->userModel('Models\\User');

    config()->set('auth.providers.users.model', $userClass);

    $resource = $tree->resource($userClass, add: ['impersonate']);
    $keys = finProtectorEntry($resource, 'desk')->keys;

    // The panel's own user class is the model here. The acting user is typed with the base class all the same.
    expect(app(UserType::class)->for(['desk'])['class'])->toBe(BaseUser::class);

    $text = finProtectorWrittenPolicy($tree, 'Policies\\UserPolicy', $userClass, BaseUser::class, $keys);

    expect($text)->toContain('public function view(AuthUser $authUser, User $user): bool')
        ->and($text)->toContain('public function update(AuthUser $authUser, User $user): bool')
        ->and($text)->toContain('public function impersonate(AuthUser $authUser, ?User $user = null): bool')
        ->and($text)->toContain("\nuse {$userClass};\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n")
        ->and(substr_count($text, "\nuse "))->toBe(2)
        ->and($text)->not->toContain('$user->can(');

    $user = new $userClass(['id' => 1]);
    $other = new $userClass(['id' => 2]);

    $this->actingAs($user);

    finProtectorExpectEachMethodAsksItsOwnKey($keys, fn (): array => [
        'viewAny' => [$resource::canViewAny()],
        'view' => [$resource::canView($other), $user->can('view', $user)],
        'create' => [$resource::canCreate()],
        'update' => [$resource::canEdit($other), $user->can('update', $other)],
        'delete' => [$resource::canDelete($other)],
        'deleteAny' => [$resource::canDeleteAny()],
        'impersonate' => [
            $resource::can('impersonate', $other),
            $resource::can('impersonate'),
            $user->can('impersonate', $other),
            $user->can('impersonate', $userClass),
        ],
    ]);
});

it('answers a user whose class does not extend the base user class with a boolean where the policy is typed with the contract', function (): void {
    $tree = HostTree::make();
    $clerk = $tree->userModel('Models\\Clerk', extendsBase: false);
    $ticket = $tree->model('Models\\Ticket');

    config()->set('auth.providers.counter-users.model', $clerk);

    $resource = $tree->resource($ticket, add: ['publish']);
    $tree->resource($ticket, panel: 'counter');

    $keys = finProtectorEntry($resource, 'counter')->keys;
    $type = app(UserType::class)->for(['desk', 'counter']);

    expect($type['class'])->toBe(Authorizable::class);

    $text = finProtectorWrittenPolicy($tree, 'Policies\\TicketPolicy', $ticket, $type['class'], $keys);

    expect($text)->toContain("\nuse Illuminate\\Contracts\\Auth\\Access\\Authorizable;\n")
        ->and($text)->toContain('public function update(Authorizable $authUser, Ticket $ticket): bool')
        ->and($text)->toContain("return \$authUser->can('{$keys['update']}');");

    $bare = new $clerk(['id' => 2]);
    $based = new User(['id' => 1]);
    $record = new $ticket;

    // The counter panel's user is the one whose class does not extend the base class.
    $this->usesPanel('counter', $bare);

    finProtectorExpectEachMethodAsksItsOwnKey($keys, fn (): array => [
        'viewAny' => [$resource::canViewAny(), $based->can('viewAny', $ticket)],
        'view' => [$resource::canView($record), $based->can('view', $record)],
        'create' => [$resource::canCreate(), $based->can('create', $ticket)],
        'update' => [$resource::canEdit($record), $bare->can('update', $record), $based->can('update', $record)],
        'delete' => [$resource::canDelete($record), $based->can('delete', $record)],
        'deleteAny' => [$resource::canDeleteAny(), $based->can('deleteAny', $ticket)],
        'publish' => [
            $resource::can('publish', $record),
            $resource::can('publish'),
            $bare->can('publish', $record),
            $bare->can('publish', $ticket),
            $based->can('publish', $record),
        ],
    ]);
});

it('shows why the contract is the fallback: typed with the base class, the same call is a TypeError for that user', function (): void {
    $tree = HostTree::make();
    $clerk = $tree->userModel('Models\\Clerk', extendsBase: false);
    $parcel = $tree->model('Models\\Parcel');

    $text = finProtectorWrittenPolicy($tree, 'Policies\\ParcelPolicy', $parcel, BaseUser::class, ['update' => 'parcel.update']);

    expect($text)->toContain('public function update(AuthUser $authUser, Parcel $parcel): bool');

    Gate::define('parcel.update', fn (): bool => true);

    // A user class that extends the base class is answered.
    expect((new User(['id' => 1]))->can('update', new $parcel))->toBeTrue();

    // One that only implements the contracts is not: the Gate hands it to the method, and PHP refuses it.
    expect(fn () => (new $clerk(['id' => 2]))->can('update', new $parcel))->toThrow(TypeError::class);
});

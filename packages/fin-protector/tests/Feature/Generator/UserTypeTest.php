<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Generator\UserType;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Foundation\Auth\User as BaseUser;

/**
 * What $authUser is typed with in a policy: Laravel's base user class, and
 * the contract where the base class would not take every user of the panels
 * that offer the model.
 *
 * The harness has two panels: desk on the web guard and counter on a guard
 * of its own, both with the fixture user class until a test changes one.
 */
it('gives Laravel\'s base user class for one panel whose user class extends it, with no note', function (): void {
    expect(is_subclass_of(User::class, BaseUser::class))->toBeTrue()
        ->and((new UserType)->for(['desk']))->toBe(['class' => BaseUser::class, 'note' => null])
        ->and((new UserType)->for(['counter']))->toBe(['class' => BaseUser::class, 'note' => null])
        ->and(app(UserType::class)->for(['desk']))->toBe(['class' => BaseUser::class, 'note' => null]);
});

it('gives the base user class where two panels on two guards share one user class of their own, and never that class', function (): void {
    expect((new UserType)->for(['desk', 'counter']))->toBe(['class' => BaseUser::class, 'note' => null])
        ->and((new UserType)->for(['counter', 'desk', 'counter']))->toBe(['class' => BaseUser::class, 'note' => null])
        ->and((new UserType)->for(['desk', 'counter'])['class'])->not->toBe(User::class);
});

it('gives the base user class where two panels have two user classes that both extend it, and says nothing about the difference', function (): void {
    $admin = HostTree::make()->userModel('Models\\Admin');

    config()->set('auth.providers.counter-users.model', $admin);

    expect((new UserType)->for(['desk', 'counter']))->toBe(['class' => BaseUser::class, 'note' => null])
        ->and((new UserType)->for(['counter', 'desk', 'counter', 'desk']))->toBe(['class' => BaseUser::class, 'note' => null])
        ->and((new UserType)->for(['counter']))->toBe(['class' => BaseUser::class, 'note' => null]);
});

it('takes the base user class itself, as a panel\'s user class, for one that the base class covers', function (): void {
    config()->set('auth.providers.counter-users.model', BaseUser::class);

    expect((new UserType)->for(['desk', 'counter']))->toBe(['class' => BaseUser::class, 'note' => null])
        ->and((new UserType)->for(['counter']))->toBe(['class' => BaseUser::class, 'note' => null]);
});

it('gives the contract where one of two user classes does not extend the base class, and a note that names that class alone', function (): void {
    $clerk = HostTree::make()->userModel('Models\\Clerk', extendsBase: false);

    config()->set('auth.providers.counter-users.model', $clerk);

    expect((new UserType)->for(['desk', 'counter']))->toBe([
        'class' => Authorizable::class,
        'note' => '$authUser is typed with the contract '.Authorizable::class.': '.$clerk.' does not extend '.BaseUser::class,
    ])
        // The other panel alone is not touched by it.
        ->and((new UserType)->for(['desk']))->toBe(['class' => BaseUser::class, 'note' => null]);
});

it('names every class that does not extend the base class, in the order of the panels, each once', function (): void {
    $tree = HostTree::make();
    $clerk = $tree->userModel('Models\\Clerk', extendsBase: false);
    $teller = $tree->userModel('Models\\Teller', extendsBase: false);

    config()->set('auth.providers.users.model', $clerk);
    config()->set('auth.providers.counter-users.model', $teller);

    expect((new UserType)->for(['desk', 'counter']))->toBe([
        'class' => Authorizable::class,
        'note' => '$authUser is typed with the contract '.Authorizable::class.': '.$clerk.' and '.$teller.' do not extend '.BaseUser::class,
    ])
        ->and((new UserType)->for(['counter', 'desk', 'counter', 'desk'])['note'])
        ->toBe('$authUser is typed with the contract '.Authorizable::class.': '.$teller.' and '.$clerk.' do not extend '.BaseUser::class);
});

it('gives the contract, and never the class itself, where the one user class of every panel does not extend the base class', function (): void {
    $clerk = HostTree::make()->userModel('Models\\Clerk', extendsBase: false);

    config()->set('auth.providers.users.model', $clerk);
    config()->set('auth.providers.counter-users.model', $clerk);

    $note = '$authUser is typed with the contract '.Authorizable::class.': '.$clerk.' does not extend '.BaseUser::class;

    expect((new UserType)->for(['desk', 'counter']))->toBe(['class' => Authorizable::class, 'note' => $note])
        ->and((new UserType)->for(['desk']))->toBe(['class' => Authorizable::class, 'note' => $note]);
});

it('gives the contract, with a note, where a panel\'s guard leads to no user class, and throws nothing', function (string $setting, mixed $value): void {
    config()->set($setting, $value);

    expect((new UserType)->for(['desk', 'counter']))->toBe([
        'class' => Authorizable::class,
        'note' => '$authUser is typed with the contract '.Authorizable::class.': no user class is known for the panel counter (found for the others: '.User::class.')',
    ])
        ->and((new UserType)->for(['counter']))->toBe([
            'class' => Authorizable::class,
            'note' => '$authUser is typed with the contract '.Authorizable::class.': no user class is known for the panel counter',
        ]);
})->with([
    'a provider without a model, as a database provider is' => ['auth.providers.counter-users', ['driver' => 'database', 'table' => 'users']],
    'a model that names a class that does not exist' => ['auth.providers.counter-users.model', 'App\\Models\\NoSuchUser'],
    'a model that is an empty string' => ['auth.providers.counter-users.model', ''],
    'a model that is no string' => ['auth.providers.counter-users.model', [User::class]],
    'a provider that is not in the config' => ['auth.guards.counter.provider', 'nobody'],
    'a guard that names no provider' => ['auth.guards.counter', ['driver' => 'session']],
    'a guard that is not in the config' => ['auth.guards.counter', null],
]);

it('throws nothing for a user class whose file does not parse, and counts its panel as one with no user class', function (): void {
    $tree = HostTree::make();
    $tree->policy('Models\\Broken', "<?php\n\nnamespace ".$tree->root."Models;\n\nclass Broken extends\n{\n");

    config()->set('auth.providers.counter-users.model', $tree->root.'Models\\Broken');

    expect((new UserType)->for(['desk', 'counter']))->toBe([
        'class' => Authorizable::class,
        'note' => '$authUser is typed with the contract '.Authorizable::class.': no user class is known for the panel counter (found for the others: '.User::class.')',
    ]);
});

it('throws nothing for a panel id that does not exist, and counts it as a panel with no user class', function (): void {
    expect((new UserType)->for(['nowhere']))->toBe([
        'class' => Authorizable::class,
        'note' => '$authUser is typed with the contract '.Authorizable::class.': no user class is known for the panel nowhere',
    ])
        ->and((new UserType)->for(['nowhere', 'desk', 'elsewhere', 'nowhere']))->toBe([
            'class' => Authorizable::class,
            'note' => '$authUser is typed with the contract '.Authorizable::class.': no user class is known for the panels nowhere, elsewhere (found for the others: '.User::class.')',
        ]);
});

it('gives the contract where no panel is named', function (): void {
    expect((new UserType)->for([]))->toBe([
        'class' => Authorizable::class,
        'note' => '$authUser is typed with the contract '.Authorizable::class.': no panel is named',
    ]);
});

it('reads a panel\'s user class however the config writes it, and names it under the class\'s own name', function (string $how): void {
    $clerk = HostTree::make()->userModel('Models\\Clerk', extendsBase: false);

    // PHP finds a loaded class under any case; a class loader does not.
    expect(class_exists($clerk))->toBeTrue();

    $written = static fn (string $class): string => $how === 'in lower case' ? strtolower($class) : '\\'.$class;

    // The fixture class is still one that extends the base class.
    config()->set('auth.providers.counter-users.model', $written(User::class));

    expect((new UserType)->for(['counter']))->toBe(['class' => BaseUser::class, 'note' => null])
        ->and((new UserType)->for(['desk', 'counter']))->toBe(['class' => BaseUser::class, 'note' => null]);

    // And one that does not extend it is still found, and named as the class names itself.
    config()->set('auth.providers.counter-users.model', $written($clerk));

    expect((new UserType)->for(['counter']))->toBe([
        'class' => Authorizable::class,
        'note' => '$authUser is typed with the contract '.Authorizable::class.': '.$clerk.' does not extend '.BaseUser::class,
    ]);

    // A panel with no user class beside it: the class that was found is named the same way.
    config()->set('auth.providers.users.model', $written(User::class));

    expect((new UserType)->for(['nowhere', 'desk'])['note'])
        ->toBe('$authUser is typed with the contract '.Authorizable::class.': no user class is known for the panel nowhere (found for the others: '.User::class.')');
})->with([
    'with a leading backslash',
    'in lower case',
]);

it('reads the config alone: a guard whose driver does not exist still has its user class', function (): void {
    $clerk = HostTree::make()->userModel('Models\\Clerk', extendsBase: false);

    config()->set('auth.guards.counter', ['driver' => 'no-such-driver', 'provider' => 'counter-users']);

    expect((new UserType)->for(['counter']))->toBe(['class' => BaseUser::class, 'note' => null]);

    config()->set('auth.providers.counter-users.model', $clerk);

    expect((new UserType)->for(['counter'])['class'])->toBe(Authorizable::class);
});

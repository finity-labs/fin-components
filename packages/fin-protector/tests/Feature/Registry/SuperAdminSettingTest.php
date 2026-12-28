<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Spatie\Permission\Models\Role;

/**
 * A user who holds the role the settings below come close to naming.
 */
function finProtectorAlmostSuperAdmin(): User
{
    $user = User::create(['name' => 'U', 'email' => 'u@example.test']);
    $user->roles()->attach(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));

    return $user;
}

it('reports a super admin setting that is no list of settings, and makes nobody a super admin by it', function (mixed $setting): void {
    config()->set('fin-protector.super_admin', $setting);

    expect(finProtectorRegistryFindings('super_admin'))->toBe([
        [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'super_admin', 'expected' => 'array'], null],
    ])
        // The command and the editor's list both read the findings here.
        ->and(array_column(FinProtector::findings(), 'subject'))->toContain('super_admin')
        ->and(SuperAdmin::holds(finProtectorAlmostSuperAdmin()))->toBeFalse();
})->with([
    'the role\'s name in its place' => ['super_admin'],
    'true' => [true],
]);

it('reports a super admin role that is no name, and makes nobody a super admin by it', function (mixed $role): void {
    config()->set('fin-protector.super_admin.role', $role);

    expect(finProtectorRegistryFindings('super_admin.role'))->toBe([
        [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'super_admin.role', 'expected' => 'the name of a role, or null'], null],
    ])
        ->and(finProtectorRegistryFindings('super_admin'))->toBe([])
        ->and(SuperAdmin::holds(finProtectorAlmostSuperAdmin()))->toBeFalse();
})->with([
    'a list' => [['super_admin']],
    'a number' => [1],
    'true' => [true],
]);

it('reports a name under super_admin that it does not know, and still reads the role beside it', function (): void {
    config()->set('fin-protector.super_admin', ['role' => 'super_admin', 'roles' => ['editor']]);

    expect(finProtectorRegistryFindings('super_admin'))->toBe([
        [FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'roles'], null],
    ])
        ->and(finProtectorRegistryFindings('super_admin.role'))->toBe([])
        ->and(SuperAdmin::holds(finProtectorAlmostSuperAdmin()))->toBeTrue();
});

it('reports nothing where no role is named', function (Closure $write): void {
    $write();

    expect(finProtectorRegistryFindings('super_admin'))->toBe([])
        ->and(finProtectorRegistryFindings('super_admin.role'))->toBe([])
        ->and(SuperAdmin::configured())->toBeNull();
})->with([
    'as shipped' => [static fn () => null],
    'an empty text' => [static fn () => config()->set('fin-protector.super_admin.role', '')],
    'the whole setting null' => [static fn () => config()->set('fin-protector.super_admin', null)],
    'no key at all' => [static fn () => config()->set('fin-protector', array_diff_key(config('fin-protector'), ['super_admin' => true]))],
]);

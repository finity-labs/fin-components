<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Roles\SuperAdmin;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Admin;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * A role model of an app's that takes the role that is there for the one it
 * was asked for, as a database does that sees no difference in capitals.
 * The name has no type, because spatie's versions give it different ones.
 */
final class FinProtectorLooseRole extends Role
{
    public static function findOrCreate($name, ?string $guardName = null): RoleContract
    {
        return self::query()->where('guard_name', $guardName)->get()->first(static fn (self $role): bool => strcasecmp((string) $role->name, (string) $name) === 0)
            ?? parent::findOrCreate($name, $guardName);
    }
}

beforeEach(function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');

    // The line about a closed Roles screen has its test elsewhere.
    Gate::policy(Role::class, stdClass::class);
});

afterEach(function (): void {
    Schema::dropIfExists('admins');
});

/**
 * One run of the command with nobody to answer a question, where the panels
 * use two guards.
 *
 * @param  array<string, mixed>  $options
 *
 * @return array{0: int, 1: list<string>, 2: bool} the exit code, the lines, and whether any statement was no select
 */
function finProtectorSuperAdminByGuard(array $options): array
{
    putenv('SHELL_VERBOSITY');
    unset($_ENV['SHELL_VERBOSITY'], $_SERVER['SHELL_VERBOSITY']);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $exit = Artisan::call('fin-protector:super-admin', [...$options, '--no-interaction' => true]);
    $wrote = array_filter(DB::getQueryLog(), static fn (array $statement): bool => ! preg_match('/^\s*(select|pragma)\b/i', $statement['query'])) !== [];

    DB::disableQueryLog();

    return [$exit, finProtectorPrinted(Artisan::output()), $wrote];
}

/**
 * A user who holds the super admin role on each of the guards.
 */
function finProtectorHolderOn(string ...$guards): User
{
    $user = User::create(['name' => 'Ada', 'email' => 'ada'.uniqid().'@example.test']);

    foreach ($guards as $guard) {
        $user->roles()->attach(Role::create(['name' => 'super_admin', 'guard_name' => $guard]));
    }

    return $user;
}

it('names what is in the way where the panel, the guard or its user model cannot be used', function (Closure $setup, array $options, string $line): void {
    User::create(['name' => 'Ada', 'email' => 'ada@example.test']);
    $setup();

    expect(finProtectorSuperAdminByGuard($options))->toBe([2, [$line], false])
        ->and(finProtectorSuperAdminByGuard([...$options, '--revoke' => true]))->toBe([2, [$line], false]);
})->with([
    '6, a panel that is not there' => [fn () => null, ['--user' => '1', '--panel' => 'nope'], 'No panel has the id nope.'],
    '7, two guards and no panel named' => [fn () => null, ['--user' => '1'], 'The panels use more than one guard. Name a panel with --panel: admin (web), staff (web), roles (web), backoffice (backoffice), office (backoffice).'],
    '8, a user model without spatie\'s trait' => [
        fn () => config()->set('auth.providers.users.model', Authenticatable::class),
        ['--user' => '1', '--panel' => 'admin'], "The guard web has no user model that uses spatie's HasRoles trait, so its users cannot hold a role.",
    ],
    '8, no user model' => [
        fn () => config()->set('auth.providers.users', ['driver' => 'database', 'table' => 'users']),
        ['--user' => '1', '--panel' => 'office'], "The guard backoffice has no user model that uses spatie's HasRoles trait, so its users cannot hold a role.",
    ],
    '9, a user model of another guard' => [
        fn () => config()->set('auth.providers.users.model', Admin::class),
        ['--user' => '1', '--panel' => 'admin'], Admin::class.' holds roles of the guard backoffice and none of web.',
    ],
]);

it('gives the role of the panel\'s guard, and takes a hold on another guard for the same', function (): void {
    [$ada, $bob] = [User::create(['name' => 'Ada', 'email' => 'ada@example.test']), User::create(['name' => 'Bob', 'email' => 'bob@example.test'])];

    // 18
    expect(finProtectorSuperAdminByGuard(['--user' => '1', '--panel' => 'office']))->toBe([0, ['Created role super_admin on backoffice', 'User 1 (ada@example.test) is a super admin now: super_admin on backoffice.'], true])
        ->and(Role::sole()->guard_name)->toBe('backoffice')
        // 17
        ->and(finProtectorSuperAdminByGuard(['--user' => '1', '--panel' => 'admin']))->toBe([0, ['User 1 (ada@example.test) is a super admin already.'], false])
        ->and(finProtectorSuperAdminByGuard(['--user' => '2', '--panel' => 'admin'])[1])->toBe(['Created role super_admin on web', 'User 2 (bob@example.test) is a super admin now: super_admin on web.'])
        ->and($ada->roles()->pluck('guard_name')->all())->toBe(['backoffice'])
        ->and($bob->roles()->pluck('guard_name')->all())->toBe(['web']);
});

it('takes the role on every guard, also on one the user model has no more', function (): void {
    $user = finProtectorHolderOn('web', 'backoffice', 'api');

    // Three lines and one user.
    expect(finProtectorSuperAdminByGuard(['--list' => true])[1])->toBe([
        "User 1 ({$user->email}) super_admin on api",
        "User 1 ({$user->email}) super_admin on backoffice",
        "User 1 ({$user->email}) super_admin on web",
        '1 user holds super_admin.',
    ]);

    expect(finProtectorSuperAdminByGuard(['--user' => '1', '--panel' => 'admin', '--revoke' => true]))->toBe([0, ["User 1 ({$user->email}) is no longer a super admin.", 'Nobody is a super admin now. To make one: php artisan fin-protector:super-admin'], true])
        ->and(DB::table('model_has_roles')->count())->toBe(0)
        ->and(SuperAdmin::holds(User::find(1)))->toBeFalse()
        ->and(Role::count())->toBe(3);
});

it('says so where only users of another guard hold the role, and takes it from none of them', function (): void {
    // 10a
    Schema::create('admins', static function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->timestamps();
    });

    $admin = Admin::create(['name' => 'Office', 'email' => 'office@example.test'])->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'backoffice']));
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.test']);

    expect($user->getKey())->toBe($admin->getKey());

    // At a terminal: a search that starts asks a question this test does not expect.
    $this->artisan('fin-protector:super-admin', ['--revoke' => true, '--panel' => 'admin'])
        ->expectsOutputToContain('No user of the guard web is a super admin, so there is nothing to take away from them.')
        ->expectsOutputToContain('Users of another guard hold the role: php artisan fin-protector:super-admin --list shows them. Where a panel signs them in, name it with --panel.')
        ->assertExitCode(0)
        ->run();

    expect(SuperAdmin::holds($admin->fresh()))->toBeTrue()
        ->and(DB::table('model_has_roles')->count())->toBe(1)
        ->and(finProtectorSuperAdminByGuard(['--list' => true])[1])->toBe(['Admin 1 (office@example.test) super_admin on backoffice', '1 user holds super_admin.']);
});

it('gives nobody a role of another spelling, and makes nobody a super admin with it', function (Closure $setup, bool $taken): void {
    Role::create(['name' => 'Super_Admin', 'guard_name' => 'web']);
    User::create(['name' => 'Ada', 'email' => 'ada@example.test']);
    $setup();

    $refused = [2, ['This database takes Super_Admin, a role that is there on web, for the same name. It makes nobody a super admin. Rename it, or name it in config/fin-protector.php.'], false];
    $given = [0, ['Created role super_admin on web', 'User 1 (ada@example.test) is a super admin now: super_admin on web.'], true];

    expect(finProtectorSuperAdminByGuard(['--user' => '1', '--panel' => 'admin']))->toBe($taken ? $refused : $given)
        ->and(DB::table('model_has_roles')->count())->toBe($taken ? 0 : 1)
        ->and(DB::table('roles')->pluck('name')->sort()->values()->all())->toBe($taken ? ['Super_Admin'] : ['Super_Admin', 'super_admin'])
        ->and(SuperAdmin::holds(User::find(1)))->toBe(! $taken);
})->with([
    '20, by the app\'s role model' => [fn () => app(PermissionRegistrar::class)->setRoleClass(FinProtectorLooseRole::class), true],
    // SQLite tells the two apart and makes the role.
    '20, by the database' => [fn () => null, fn (): bool => DB::getDriverName() === 'mysql'],
]);

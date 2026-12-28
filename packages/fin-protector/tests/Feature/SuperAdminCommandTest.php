<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Commands\SuperAdminCommand;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Member;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

const FIN_PROTECTOR_SCREEN_CLOSED = 'The Roles screen stays closed on admin: the role model has no policy. Call registerRolePolicy() on the plugin.';

/**
 * An app whose scope hides every member who has given no phone yet, and
 * whose own listener lets a member be stored without one.
 */
final class FinProtectorShyMember extends Member
{
    protected static function booted(): void
    {
        self::addGlobalScope('reached', static fn (Builder $members): Builder => $members->where('phone', '!=', ''));
        self::creating(static function (self $member): void {
            $member->phone ??= '';
        });
    }
}

beforeEach(function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');
});

afterEach(function (): void {
    SuperAdminCommand::prohibit(false);
    app(PermissionRegistrar::class)->teams = false;

    Schema::dropIfExists('fin_protector_members');
});

/**
 * One run of the command as a script makes it, with nobody to answer a
 * question. A verbosity an earlier run left in SHELL_VERBOSITY is taken
 * away first, for the reason finProtectorGenerate() gives.
 *
 * @param  array<string, mixed>  $options
 *
 * @return array{0: int, 1: list<string>, 2: list<string>, 3: string} the exit code, the lines, the tables of every statement that is no select, and the text as it was printed
 */
function finProtectorSuperAdmin(array $options = []): array
{
    putenv('SHELL_VERBOSITY');
    unset($_ENV['SHELL_VERBOSITY'], $_SERVER['SHELL_VERBOSITY']);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $exit = Artisan::call('fin-protector:super-admin', [...$options, '--no-interaction' => true]);
    $printed = Artisan::output();
    $wrote = [];

    foreach (DB::getQueryLog() as $statement) {
        if (! preg_match('/^\s*(select|pragma)\b/i', $statement['query'])) {
            $wrote[] = preg_match('/^\s*(?:insert into|update|delete from)\s+[`"]?(\w+)/i', $statement['query'], $table) ? $table[1] : $statement['query'];
        }
    }

    DB::disableQueryLog();

    return [$exit, finProtectorPrinted($printed), array_values(array_unique($wrote)), $printed];
}

/**
 * A user of the app, who holds the super admin role where that is asked.
 */
function finProtectorPerson(string $name, bool $holds = false): User
{
    $user = User::create(['name' => ucfirst($name), 'email' => $name.'@example.test']);

    return $holds ? $user->assignRole(Role::findOrCreate('super_admin', 'web')) : $user;
}

/**
 * A user whose row is gone, while the row that gave them the role is there.
 */
function finProtectorGonePerson(string $name): void
{
    DB::table('users')->where('id', finProtectorPerson($name, holds: true)->getKey())->delete();
}

/**
 * Members in place of the users, on a table where two can have one address.
 * On SQLite the address takes a blank at its end for no difference, so the
 * database finds more than it should there as well.
 *
 * @param  class-string<Member>  $model
 *
 * @return list<Member>
 */
function finProtectorMembers(array $addresses = [], string $model = Member::class): array
{
    Schema::create('fin_protector_members', static function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $address = $table->string('email');
        $table->string('password')->nullable();
        $table->string('phone');
        $table->softDeletes();

        if (DB::getDriverName() === 'sqlite') {
            $address->collation('rtrim');
        }
    });

    config()->set('auth.providers.users.model', $model);

    return array_map(static fn (string $address): Member => $model::create(['name' => 'M', 'email' => $address, 'phone' => '1']), $addresses);
}

/**
 * Who holds which role, as user id => role id.
 *
 * @return array<int, int>
 */
function finProtectorHoldsByKey(): array
{
    return DB::table('model_has_roles')->orderBy('model_id')->pluck('role_id', 'model_id')->all();
}

/**
 * A run at a terminal where the app has no user, with Filament's three
 * questions answered.
 */
function finProtectorFirstUser(PendingCommand $command): PendingCommand
{
    return $command
        ->expectsOutputToContain('This app has no user yet, so Filament makes one first.')
        ->expectsQuestion('Name', 'Ada')
        ->expectsQuestion('Email address', 'ada@example.test')
        ->expectsQuestion('Password', 'xylophone-quartz');
}

it('answers each state with its lines and its exit code, and writes to no table but the two it names', function (Closure $setup, array $options, int $exit, array $lines, array $wrote): void {
    $setup();

    expect(array_slice(finProtectorSuperAdmin($options), 0, 3))->toBe([$exit, $lines, $wrote]);
})->with([
    '1, switched off by the app' => [
        function (): void {
            finProtectorPerson('ada');
            SuperAdminCommand::prohibit();
        },
        ['--user' => '1'], 1, ['WARN This command is prohibited from running in this environment.'], [],
    ],
    '1, switched off by the app, for the list too' => [
        function (): void {
            finProtectorPerson('ada', holds: true);
            SuperAdminCommand::prohibit();
        },
        ['--list' => true], 1, ['WARN This command is prohibited from running in this environment.'], [],
    ],
    '3, teams are on' => [
        function (): void {
            finProtectorPerson('ada');
            app(PermissionRegistrar::class)->teams = true;
        },
        ['--user' => '1'], 2, ["spatie's teams are on, so nobody is a super admin, whatever config/fin-protector.php names."], [],
    ],
    '3, teams are on, for the list too' => [
        function (): void {
            finProtectorPerson('ada', holds: true);
            app(PermissionRegistrar::class)->teams = true;
        },
        ['--list' => true], 2, ["spatie's teams are on, so nobody is a super admin, whatever config/fin-protector.php names."], [],
    ],
    '4, the list with a user' => [
        fn (): User => finProtectorPerson('ada', holds: true),
        ['--list' => true, '--user' => '1'], 2, ['--list shows everyone who holds the role and takes no other option.'], [],
    ],
    '4, the list with a panel' => [
        fn (): User => finProtectorPerson('ada', holds: true),
        ['--list' => true, '--panel' => 'admin'], 2, ['--list shows everyone who holds the role and takes no other option.'], [],
    ],
    '4, the list while taking away' => [
        fn (): User => finProtectorPerson('ada', holds: true),
        ['--list' => true, '--revoke' => true], 2, ['--list shows everyone who holds the role and takes no other option.'], [],
    ],
    '5, nobody to list' => [
        fn (): User => finProtectorPerson('ada'),
        ['--list' => true], 0, ['Nobody is a super admin. To make one: php artisan fin-protector:super-admin'], [],
    ],
    '5, a list of one, and one who is gone' => [
        function (): void {
            finProtectorPerson('ada', holds: true);
            finProtectorGonePerson('bob');
        },
        ['--list' => true], 0, ['User 1 (ada@example.test) super_admin on web', 'User 2 (gone) super_admin on web', '1 user holds super_admin.'], [],
    ],
    '5, a list of three' => [
        function (): void {
            array_map(static fn (string $name): User => finProtectorPerson($name, holds: true), ['ada', 'bob', 'cid']);
        },
        ['--list' => true], 0, ['User 1 (ada@example.test) super_admin on web', 'User 2 (bob@example.test) super_admin on web', 'User 3 (cid@example.test) super_admin on web', '3 users hold super_admin.'], [],
    ],
    '5, a list of nobody but one who is gone' => [
        fn () => finProtectorGonePerson('ada'),
        ['--list' => true], 0, ['User 1 (gone) super_admin on web', 'Nobody is a super admin. To make one: php artisan fin-protector:super-admin'], [],
    ],
    '10, nobody to take it from' => [
        fn (): User => finProtectorPerson('ada'),
        ['--revoke' => true], 0, ['Nobody is a super admin, so there is nothing to take away.'], [],
    ],
    '11, an app with no user' => [
        fn () => null,
        [], 2, ['This app has no user yet. Make one with php artisan make:filament-user, then run this command with --user.'], [],
    ],
    '14, no user named' => [
        fn (): User => finProtectorPerson('ada'),
        [], 2, ['Name the user with --user, by id or email address.'], [],
    ],
    '14, no user named to take it from' => [
        fn (): User => finProtectorPerson('ada', holds: true),
        ['--revoke' => true], 2, ['Name the user with --user, by id or email address.'], [],
    ],
    '15, an id nobody has' => [
        fn (): User => finProtectorPerson('ada'),
        ['--user' => '99'], 2, ['No user with the id 99 is found.'], [],
    ],
    '15, an address nobody has' => [
        fn (): User => finProtectorPerson('ada'),
        ['--user' => 'bob@example.test'], 2, ['No user with the email address bob@example.test is found.'], [],
    ],
    '16, two of one address' => [
        fn (): array => finProtectorMembers(['ann@example.test', 'ann@example.test']),
        ['--user' => 'ann@example.test'], 2, ['More than one user has the email address ann@example.test: name one by id.'], [],
    ],
    '16, no column for an address' => [
        function (): void {
            finProtectorMembers(['ann@example.test']);
            Schema::table('fin_protector_members', static fn (Blueprint $table) => $table->dropColumn('email'));
        },
        ['--user' => 'ann@example.test'], 2, ['The table of the users has no email column: name the user by id.'], [],
    ],
    '17, held already' => [
        fn (): User => finProtectorPerson('ada', holds: true),
        ['--user' => '1'], 0, ['User 1 (ada@example.test) is a super admin already.'], [],
    ],
    '18, given, and the role made' => [
        fn (): User => finProtectorPerson('ada'),
        ['--user' => 'ada@example.test'], 0, ['Created role super_admin on web', 'User 1 (ada@example.test) is a super admin now: super_admin on web.', FIN_PROTECTOR_SCREEN_CLOSED], ['roles', 'model_has_roles'],
    ],
    '18, given a role that is there' => [
        function (): void {
            finProtectorPerson('ada', holds: true);
            finProtectorPerson('bob');
        },
        ['--user' => '2'], 0, ['User 2 (bob@example.test) is a super admin now: super_admin on web.', FIN_PROTECTOR_SCREEN_CLOSED], ['model_has_roles'],
    ],
    '18, given to a user with no address' => [
        function (): void {
            finProtectorMembers(['ann@example.test']);
            Schema::table('fin_protector_members', static fn (Blueprint $table) => $table->dropColumn('email'));
        },
        ['--user' => '1'], 0, ['Created role super_admin on web', 'Member 1 (M) is a super admin now: super_admin on web.', FIN_PROTECTOR_SCREEN_CLOSED], ['roles', 'model_has_roles'],
    ],
    '21, taken from one of two' => [
        function (): void {
            finProtectorPerson('ada', holds: true);
            finProtectorPerson('bob', holds: true);
        },
        ['--user' => '1', '--revoke' => true], 0, ['User 1 (ada@example.test) is no longer a super admin.'], ['model_has_roles'],
    ],
    '21, taken from the last, beside one who is gone' => [
        function (): void {
            finProtectorPerson('ada', holds: true);
            finProtectorGonePerson('bob');
        },
        ['--user' => 'ada@example.test', '--revoke' => true], 0, ['User 1 (ada@example.test) is no longer a super admin.', 'Nobody is a super admin now. To make one: php artisan fin-protector:super-admin'], ['model_has_roles'],
    ],
    '22, taken from one who does not hold it' => [
        function (): void {
            finProtectorPerson('ada', holds: true);
            finProtectorPerson('bob');
        },
        ['--user' => '2', '--revoke' => true], 0, ['User 2 (bob@example.test) is no super admin, so nothing was changed.'], [],
    ],
]);

it('prints the line for the config where no role is named, and does nothing else', function (array $options): void {
    config()->set('fin-protector.super_admin.role', null);

    finProtectorPerson('ada', holds: true);

    [$exit, , $wrote, $printed] = finProtectorSuperAdmin($options);

    expect($exit)->toBe(2)
        ->and($wrote)->toBe([])
        ->and($printed)->toBe(<<<'TEXT'

  No super admin role is named.
  Set this in config/fin-protector.php:

      'super_admin' => ['role' => 'super_admin'],

  Everyone who holds that role is a super admin from then on.


TEXT);
})->with([
    '2, no option' => [[]],
    '2, a user' => [['--user' => '1']],
    '2, the list' => [['--list' => true]],
    '2, taking away' => [['--revoke' => true, '--user' => '1']],
]);

it('says as well that the config is cached, where it is', function (): void {
    config()->set('fin-protector.super_admin.role', null);

    // Laravel takes the config for cached where this one file is there, and newer versions keep the answer. The file stands in a folder of the test's own.
    $bootstrap = sys_get_temp_dir().'/fin-protector-cached-'.uniqid();
    mkdir($bootstrap.'/cache', 0755, true);
    file_put_contents($bootstrap.'/cache/config.php', "<?php\n\nreturn [];\n");
    app()->useBootstrapPath($bootstrap);
    app()->forgetInstance('config_loaded_from_cache');

    try {
        [$exit, , $wrote, $printed] = finProtectorSuperAdmin();
    } finally {
        unlink($bootstrap.'/cache/config.php');
        rmdir($bootstrap.'/cache');
        rmdir($bootstrap);
    }

    expect($exit)->toBe(2)
        ->and($wrote)->toBe([])
        ->and($printed)->toBe(<<<'TEXT'

  No super admin role is named.
  Set this in config/fin-protector.php:

      'super_admin' => ['role' => 'super_admin'],

  Everyone who holds that role is a super admin from then on.
  The config is cached: run php artisan config:cache after the change.


TEXT);
});

it('leaves every permission and what a role or a user holds of them as it was', function (): void {
    $permission = Permission::create(['name' => 'thing.view', 'guard_name' => 'web']);
    Role::create(['name' => 'super_admin', 'guard_name' => 'web'])->givePermissionTo($permission);
    finProtectorPerson('ada')->givePermissionTo($permission);

    $rows = static fn (): array => array_map(static fn (string $table): string => (string) DB::table($table)->get()->toJson(), ['permissions', 'role_has_permissions', 'model_has_permissions']);
    $before = $rows();

    expect(finProtectorSuperAdmin(['--user' => '1'])[0])->toBe(0)
        ->and(SuperAdmin::holds(User::find(1)))->toBeTrue()
        ->and($rows())->toBe($before)
        ->and(finProtectorSuperAdmin(['--user' => '1', '--revoke' => true])[0])->toBe(0)
        ->and(SuperAdmin::holds(User::find(1)))->toBeFalse()
        ->and($rows())->toBe($before)
        // The role itself stays, with nobody in it.
        ->and(Role::pluck('name')->all())->toBe(['super_admin']);
});

it('takes a value for an address where it holds an @ and for an id where not, and never for both', function (): void {
    User::create(['name' => 'Ada', 'email' => '2']);
    finProtectorPerson('bob');

    // The database finds user 2 for this one, here and on MySQL.
    expect(User::find('02')?->getKey())->toBe(2);

    foreach (['1abc' => 'id', '02' => 'id', '1x@example.test' => 'email address'] as $value => $kind) {
        expect(array_slice(finProtectorSuperAdmin(['--user' => (string) $value]), 0, 3))->toBe([2, ["No user with the {$kind} {$value} is found."], []]);
    }

    expect(finProtectorSuperAdmin(['--user' => '2'])[1])->toContain('User 2 (bob@example.test) is a super admin now: super_admin on web.')
        ->and(array_keys(finProtectorHoldsByKey()))->toBe([2]);
});

it('never takes another person\'s address for the one it was given', function (): void {
    $onMysql = DB::getDriverName() === 'mysql';

    finProtectorMembers(['jóse@example.test']);

    $nobody = static fn (string $address): array => [2, ['No user with the email address '.trim($address).' is found.'], []];
    // The gap a blank at the end leaves in the line is closed by the helper that reads it.
    $ask = static fn (string $address, array $more = []): array => array_slice(finProtectorSuperAdmin(['--user' => $address, ...$more]), 0, 3);

    expect($ask('jose@example.test'))->toBe($nobody('jose@example.test'))
        ->and(finProtectorHoldsByKey())->toBe([])
        ->and(Role::count())->toBe(0);

    // Whether capitals make a difference is the database's to say.
    expect($ask('JÓSE@example.test', ['--revoke' => true]))->toBe($onMysql ? [0, ['Member 1 (jóse@example.test) is no super admin, so nothing was changed.'], []] : $nobody('JÓSE@example.test'));

    Member::create(['name' => 'M', 'email' => 'jose@example.test', 'phone' => '1']);

    expect(Member::where('email', 'jose@example.test')->count())->toBe($onMysql ? 2 : 1)
        ->and($ask('jose@example.test ', ['--revoke' => true]))->toBe($nobody('jose@example.test '))
        ->and($ask('jose@example.test')[1])->toContain('Member 2 (jose@example.test) is a super admin now: super_admin on web.')
        ->and(array_keys(finProtectorHoldsByKey()))->toBe([2]);
});

it('asks who gets the role, by a part of a name or an address', function (): void {
    foreach (['ada', 'bob', 'bobby'] as $name) {
        finProtectorPerson($name);
    }

    $this->artisan('fin-protector:super-admin')
        ->expectsQuestion('Who gets the role?', 'bob')
        ->expectsChoice('Who gets the role?', '3', ['2' => 'User 2 (bob@example.test)', '3' => 'User 3 (bobby@example.test)'])
        ->expectsOutputToContain('User 3 (bobby@example.test) is a super admin now: super_admin on web.')
        ->assertExitCode(0)
        ->run();

    expect(array_keys(finProtectorHoldsByKey()))->toBe([3]);

    // No more than ten at once, however many there are.
    foreach (range(1, 12) as $number) {
        finProtectorPerson('crew'.$number);
    }

    $this->artisan('fin-protector:super-admin')
        ->expectsQuestion('Who gets the role?', 'crew')
        ->expectsChoice('Who gets the role?', '4', collect(range(4, 13))->mapWithKeys(static fn (int $id): array => [(string) $id => 'User '.$id.' (crew'.($id - 3).'@example.test)'])->all())
        ->assertExitCode(0)
        ->run();
});

it('asks who loses the role, and offers those who hold it and are there', function (): void {
    finProtectorPerson('ada', holds: true);
    finProtectorGonePerson('bob');
    finProtectorPerson('cid')->roles()->attach(Role::create(['name' => 'Super_Admin', 'guard_name' => 'api']));
    finProtectorPerson('dee', holds: true);

    $this->artisan('fin-protector:super-admin', ['--revoke' => true])
        ->expectsQuestion('Who loses the role?', '')
        ->expectsChoice('Who loses the role?', '4', ['1' => 'User 1 (ada@example.test)', '4' => 'User 4 (dee@example.test)'])
        ->expectsOutputToContain('User 4 (dee@example.test) is no longer a super admin.')
        ->doesntExpectOutputToContain('Nobody is a super admin now.')
        ->assertExitCode(0)
        ->run();

    expect(array_keys(finProtectorHoldsByKey()))->toBe([1, 2, 3]);
});

it('starts no search where there is nobody to take the role from', function (Closure $setup): void {
    $setup();

    $before = finProtectorHoldsByKey();

    // At a terminal: a search that starts asks a question this test does not expect.
    $this->artisan('fin-protector:super-admin', ['--revoke' => true])
        ->expectsOutputToContain('Nobody is a super admin, so there is nothing to take away.')
        ->assertExitCode(0)
        ->run();

    expect(finProtectorHoldsByKey())->toBe($before);
})->with([
    '10, no role' => [fn (): User => finProtectorPerson('ada')],
    '10, a role nobody holds' => [
        function (): void {
            finProtectorPerson('ada');
            Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
        },
    ],
    '10, a holder who is gone while somebody else is there' => [
        function (): void {
            finProtectorGonePerson('ada');
            finProtectorPerson('bob');
        },
    ],
]);

it('shows a soft-deleted holder, takes the role from them, and does not count them', function (): void {
    [$ann, $bob] = finProtectorMembers(['ann@example.test', 'bob@example.test']);
    $role = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
    $ann->assignRole($role);
    $bob->assignRole($role);
    $bob->delete();

    $deleted = 'Member 2 (bob@example.test) (deleted)';
    $nobodyNow = 'Nobody is a super admin now. To make one: php artisan fin-protector:super-admin';

    expect(finProtectorSuperAdmin(['--list' => true])[1])->toBe(['Member 1 (ann@example.test) super_admin on web', $deleted.' super_admin on web', '1 user holds super_admin.'])
        // Giving looks at the users as the app shows them.
        ->and(array_slice(finProtectorSuperAdmin(['--user' => '2']), 0, 2))->toBe([2, ['No user with the id 2 is found.']])
        // The last one who can sign in.
        ->and(finProtectorSuperAdmin(['--user' => '1', '--revoke' => true])[1])->toBe(['Member 1 (ann@example.test) is no longer a super admin.', $nobodyNow])
        ->and(finProtectorSuperAdmin(['--list' => true])[1])->toBe([$deleted.' super_admin on web', 'Nobody is a super admin. To make one: php artisan fin-protector:super-admin']);

    $this->artisan('fin-protector:super-admin', ['--revoke' => true])
        ->expectsQuestion('Who loses the role?', '')
        ->expectsChoice('Who loses the role?', '2', ['2' => $deleted])
        ->expectsOutputToContain($deleted.' is no longer a super admin.')
        ->expectsOutputToContain($nobodyNow)
        ->assertExitCode(0)
        ->run();

    expect(finProtectorHoldsByKey())->toBe([]);

    $ann->assignRole($role);
    $bob->assignRole($role);

    expect(finProtectorSuperAdmin(['--user' => '2', '--revoke' => true])[1])->toBe([$deleted.' is no longer a super admin.'])
        ->and(array_keys(finProtectorHoldsByKey()))->toBe([1]);
});

it('says that the Roles screen stays closed only where the role model has no policy and no plugin brings the package\'s', function (Closure $setup, bool $closed): void {
    $setup();
    finProtectorPerson('ada');

    expect(in_array(FIN_PROTECTOR_SCREEN_CLOSED, finProtectorSuperAdmin(['--user' => '1'])[1], true))->toBe($closed);
})->with([
    '19, no policy' => [fn () => null, true],
    '19, a policy of the app\'s' => [fn () => Gate::policy(Role::class, OpenRolePolicy::class), false],
    '19, the plugin brings the package\'s' => [fn () => FinProtectorPlugin::on(Filament::getPanel('admin'))->registerRolePolicy(), false],
]);

it('asks for no confirmation in production and says the same there', function (): void {
    finProtectorPerson('ada');

    $run = static fn (): array => [finProtectorSuperAdmin(['--user' => '1']), finProtectorSuperAdmin(['--user' => '1', '--revoke' => true])];

    $elsewhere = $run();
    Role::query()->delete();

    $this->app->detectEnvironment(static fn (): string => 'production');

    expect($this->app->isProduction())->toBeTrue()
        ->and($run())->toBe($elsewhere)
        ->and(array_column($elsewhere, 0))->toBe([0, 0])
        // One empty line above, also in a process that ran the command before.
        ->and($elsewhere[1][3])->toStartWith("\n  User 1 (ada@example.test) is no longer a super admin.\n")
        ->and(array_column($elsewhere, 2))->toBe([['roles', 'model_has_roles'], ['model_has_roles']]);
});

it('has Filament make the first user of an app and gives them the role', function (): void {
    // 12
    finProtectorFirstUser($this->artisan('fin-protector:super-admin'))
        ->expectsOutputToContain('User 1 (ada@example.test) is a super admin now: super_admin on web.')
        ->assertExitCode(0)
        ->run();

    expect(User::pluck('email')->all())->toBe(['ada@example.test'])
        ->and(SuperAdmin::holds(User::find(1)))->toBeTrue();
});

it('gives the role to the user Filament made and not to an older one the app hides', function (): void {
    finProtectorMembers(['old@example.test'], FinProtectorShyMember::class);
    FinProtectorShyMember::query()->update(['phone' => '']);

    // The app shows no user, and it shows none afterwards: the new one is hidden as well.
    finProtectorFirstUser($this->artisan('fin-protector:super-admin'))
        ->expectsOutputToContain('FinProtectorShyMember 2 (ada@example.test) is a super admin now: super_admin on web.')
        ->assertExitCode(0)
        ->run();

    expect(FinProtectorShyMember::count())->toBe(0)
        ->and(array_keys(finProtectorHoldsByKey()))->toBe([2])
        ->and(finProtectorSuperAdmin(['--list' => true])[1])->toBe(['FinProtectorShyMember 2 (ada@example.test) super_admin on web', '1 user holds super_admin.'])
        // Taking away looks past the scope.
        ->and(finProtectorSuperAdmin(['--user' => '2', '--revoke' => true])[0])->toBe(0)
        ->and(finProtectorHoldsByKey())->toBe([]);
});

it('gives nobody the role where more than one user was made', function (): void {
    // 13b. The app's listener is there before the command starts, so its user has its event first.
    User::created(static function (User $user): void {
        if ($user->email !== 'second@example.test') {
            User::create(['name' => 'Second', 'email' => 'second@example.test']);
        }
    });

    finProtectorFirstUser($this->artisan('fin-protector:super-admin'))
        ->expectsOutputToContain('More than one user was made, so nobody got the role. Run this command again and name one with --user.')
        ->assertExitCode(2)
        ->run();

    expect(User::orderBy('id')->pluck('email')->all())->toBe(['ada@example.test', 'second@example.test'])
        ->and(Role::count())->toBe(0)
        ->and(finProtectorHoldsByKey())->toBe([]);
});

it('gives nobody the role where no user was made', function (): void {
    // 13a
    User::creating(static fn (): bool => false);

    finProtectorFirstUser($this->artisan('fin-protector:super-admin'))
        ->expectsOutputToContain('Filament made no user, so nobody got the role.')
        ->assertExitCode(2)
        ->run();

    expect(User::count())->toBe(0)
        ->and(Role::count())->toBe(0);
});

it('names the class of an error in Filament\'s command and prints and logs nothing else of it', function (Closure $setup, string $error, int $users): void {
    // 13
    $model = $setup();
    $logged = [];

    Event::listen(MessageLogged::class, static function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message->message;
    });

    $command = finProtectorFirstUser($this->artisan('fin-protector:super-admin'))
        ->expectsOutputToContain("Filament's command ended in an error ({$error}), so nobody got the role. Make the first user the way your app does it, then run this command with --user.");

    // Read in everything that is printed, the error output with it: both are one in a test.
    foreach (['insert', '$2y$', 'ada@example.test', 'xylophone-quartz', 'SQLSTATE', 'a listener of the app'] as $part) {
        $command->doesntExpectOutputToContain($part);
    }

    $command->assertExitCode(2)->run();

    expect($logged)->toBe([])
        ->and($model::count())->toBe($users)
        ->and(Role::count())->toBe(0)
        ->and(finProtectorHoldsByKey())->toBe([]);
})->with([
    '13, the insert fails' => [
        function (): string {
            finProtectorMembers();

            return Member::class;
        },
        'QueryException', 0,
    ],
    '13, a listener of the app\'s throws after the user was stored' => [
        function (): string {
            User::created(static fn () => throw new RuntimeException('a listener of the app: ada@example.test'));

            return User::class;
        },
        'RuntimeException', 1,
    ],
]);

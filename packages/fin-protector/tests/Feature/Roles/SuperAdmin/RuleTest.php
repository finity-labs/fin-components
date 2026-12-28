<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\FinProtectorServiceProvider;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OwnRolesUser;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** An app's own provider, whose rule on the Gate carelessly says no to everything. It adds it in register(), before any provider boots. */
final class FinProtectorCarelessProvider extends ServiceProvider
{
    public function register(): void
    {
        Gate::before(static fn (): bool => false);
    }
}

/** Providers of an app's own, registered after the package's, for a test that names some and loads the application again. */
trait FinProtectorHasAppProviders
{
    /** @var list<class-string<ServiceProvider>> */
    public array $appProviders = [];

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), ...$this->appProviders];
    }
}

uses(FinProtectorHasAppProviders::class);

afterEach(function (): void {
    app(PermissionRegistrar::class)->teams = false;

    Model::preventLazyLoading(false);
    Model::preventAccessingMissingAttributes(false);
});

/**
 * A user as a request finds them: read from the database, with no relation
 * loaded. With a name they hold the role of exactly that name on the guard.
 */
function finProtectorHolder(?string $role = null, string $guard = 'web'): User
{
    $user = User::create(['name' => 'U', 'email' => 'u'.uniqid().'@example.test']);

    if ($role !== null) {
        $user->roles()->attach(Role::query()->where(['name' => $role, 'guard_name' => $guard])->first() ?? Role::create(['name' => $role, 'guard_name' => $guard]));
    }

    return $user->fresh();
}

/**
 * The callbacks on the Gate that this package put there.
 *
 * @return list<mixed>
 */
function finProtectorGateCallbacks(): array
{
    $gate = app(GateContract::class);
    $provider = (new ReflectionClass(FinProtectorServiceProvider::class))->getFileName();

    return array_values(array_filter(
        (new ReflectionProperty($gate, 'beforeCallbacks'))->getValue($gate),
        static fn (mixed $callback): bool => $callback instanceof Closure && (new ReflectionFunction($callback))->getFileName() === $provider,
    ));
}

it('passes everything the Gate is asked for a super admin and nothing else, and changes no answer for anybody else', function (): void {
    $policy = new class
    {
        /** @var list<string> */
        public array $asked = [];

        public function before(User $user, string $ability): ?bool
        {
            $this->asked[] = 'before '.$ability;

            return null;
        }

        public function viewAny(User $user): bool
        {
            $this->asked[] = 'viewAny';

            return false;
        }

        public function update(User $user, Thing $thing): bool
        {
            $this->asked[] = 'update';

            return false;
        }
    };

    app()->instance($policy::class, $policy);
    Gate::policy(Thing::class, $policy::class);
    Gate::define('defined-no', static fn (): bool => false);
    Gate::define('defined-yes', static fn (): bool => true);

    $middlewares = [
        'can' => 'can:nobody-defined',
        'permission' => PermissionMiddleware::class.':thing.publish',
        'role' => RoleMiddleware::class.':editor',
    ];

    foreach ($middlewares as $path => $middleware) {
        Route::get('/asks-'.$path, static fn (): string => 'ok')->middleware(['web', $middleware]);
    }

    // The editor's role holds one permission and the super admin's none, so each question that spatie answers from the rows can say yes to somebody.
    $superAdmin = finProtectorHolder('super_admin');
    $editor = finProtectorHolder('editor');

    Role::findByName('editor', 'web')->givePermissionTo(Permission::create(['name' => 'thing.view', 'guard_name' => 'web']));
    Permission::create(['name' => 'thing.publish', 'guard_name' => 'web']);

    $thing = Thing::create(['name' => 'T']);
    $role = Role::findByName('editor', 'web');

    /** @var array<string, array{0: Closure(User): mixed, 1: mixed, 2: mixed}> $table the question, the super admin's answer, the editor's */
    $table = [
        'an ability nobody defined' => [static fn (User $user): bool => $user->can('nobody-defined'), true, false],
        'a gate that says no' => [static fn (User $user): bool => $user->can('defined-no'), true, false],
        'a gate that says yes' => [static fn (User $user): bool => $user->can('defined-yes'), true, true],
        'a permission nobody holds' => [static fn (User $user): bool => $user->can('thing.publish'), true, false],
        'a permission the editor holds' => [static fn (User $user): bool => $user->can('thing.view'), true, true],
        'a policy method that says no, on a record' => [static fn (User $user): bool => $user->can('update', $thing), true, false],
        'a policy method that says no, on a class' => [static fn (User $user): bool => $user->can('viewAny', Thing::class), true, false],
        'a policy without the method' => [static fn (User $user): bool => $user->can('archive', $thing), true, false],
        'a model with no policy' => [static fn (User $user): bool => $user->can('update', $role), true, false],
        'Gate::forUser()' => [static fn (User $user): bool => Gate::forUser($user)->allows('defined-no'), true, false],
        'inspect()' => [static fn (User $user): bool => Gate::forUser($user)->inspect('defined-no')->allowed(), true, false],
        'any()' => [static fn (User $user): bool => Gate::forUser($user)->any(['nobody-defined', 'defined-no']), true, false],
        'none()' => [static fn (User $user): bool => Gate::forUser($user)->none(['nobody-defined', 'defined-no']), false, true],
        'cannot()' => [static fn (User $user): bool => $user->cannot('nobody-defined'), false, true],
        'the can: middleware' => [fn (User $user): int => $this->actingAs($user)->get('/asks-can')->status(), 200, 403],
        'spatie\'s permission: middleware' => [fn (User $user): int => $this->actingAs($user)->get('/asks-permission')->status(), 200, 403],

        // spatie answers these from the rows and never asks the Gate.
        'hasPermissionTo()' => [static fn (User $user): bool => $user->hasPermissionTo('thing.view'), false, true],
        'checkPermissionTo()' => [static fn (User $user): bool => $user->checkPermissionTo('thing.view'), false, true],
        'hasAnyPermission()' => [static fn (User $user): bool => $user->hasAnyPermission(['thing.view', 'thing.publish']), false, true],
        'hasRole() of another role' => [static fn (User $user): bool => $user->hasRole('editor'), false, true],
        'spatie\'s role: middleware' => [fn (User $user): int => $this->actingAs($user)->get('/asks-role')->status(), 403, 200],
    ];

    $answers = static fn (User $user): array => array_map(static fn (array $row): mixed => $row[0]($user->fresh()), $table);
    $asked = ['before update', 'update', 'before viewAny', 'viewAny'];

    // No role is named: this is what the editor is told, and the policy is asked.
    expect($answers($editor))->toBe(array_map(static fn (array $row): mixed => $row[2], $table))
        ->and($policy->asked)->toBe($asked);

    config()->set('fin-protector.super_admin.role', 'super_admin');
    $policy->asked = [];

    expect($answers($superAdmin))->toBe(array_map(static fn (array $row): mixed => $row[1], $table))
        // Neither a method of the policy nor its own before() was called.
        ->and($policy->asked)->toBe([])
        ->and($answers($editor))->toBe(array_map(static fn (array $row): mixed => $row[2], $table))
        ->and($policy->asked)->toBe($asked);
});

it('passes a super admin before a rule the app adds in a provider\'s register(), and gives nobody else anything', function (): void {
    $this->appProviders = [FinProtectorCarelessProvider::class];
    $this->reloadApplication();

    $loaded = array_keys(app()->getLoadedProviders());

    // An app's own providers are registered after those of its packages.
    expect(array_search(FinProtectorCarelessProvider::class, $loaded, true))->toBeGreaterThan(array_search(FinProtectorServiceProvider::class, $loaded, true));

    Gate::define('defined-yes', static fn (): bool => true);

    $superAdmin = finProtectorHolder('super_admin');
    $editor = finProtectorHolder('editor');

    Role::findByName('editor', 'web')->givePermissionTo(Permission::create(['name' => 'thing.view', 'guard_name' => 'web']));

    $answers = static fn (User $user): array => array_map(static fn (string $ability): bool => $user->fresh()->can($ability), ['nobody-defined', 'defined-yes', 'thing.view']);

    // No role is named: the app's rule is what everybody is told.
    expect($answers($superAdmin))->toBe([false, false, false])
        ->and($answers($editor))->toBe([false, false, false]);

    config()->set('fin-protector.super_admin.role', 'super_admin');

    expect($answers($superAdmin))->toBe([true, true, true])
        ->and($answers($editor))->toBe([false, false, false])
        ->and(finProtectorGateCallbacks())->toHaveCount(1);
});

it('takes for a super admin who holds a role of exactly the name, on any guard, and nobody else', function (string $named, ?string $held, string $guard, bool $expected): void {
    config()->set('fin-protector.super_admin.role', $named);

    $user = finProtectorHolder($held, $guard);

    expect(SuperAdmin::role())->toBe($named)
        ->and(SuperAdmin::holds($user))->toBe($expected)
        ->and($user->fresh()->can('nobody-defined'))->toBe($expected);
})->with([
    'the role on web' => ['super_admin', 'super_admin', 'web', true],
    'the role on backoffice' => ['super_admin', 'super_admin', 'backoffice', true],
    'another role' => ['super_admin', 'editor', 'web', false],
    'no role' => ['super_admin', null, 'web', false],
    'another case' => ['super_admin', 'Super_Admin', 'web', false],
    'a blank at the end' => ['super_admin', 'super_admin ', 'web', false],
    'a role whose name holds a pipe' => ['super_admin', 'a|super_admin', 'web', false],
    'one half of a named role with a pipe' => ['a|super_admin', 'super_admin', 'web', false],
    'a named role with a pipe' => ['a|super_admin', 'a|super_admin', 'web', true],
    'a number PHP takes for the same' => ['100', '1e2', 'web', false],
    'a role called by a number' => ['100', '100', 'web', true],
]);

it('takes no guest, no user model without spatie\'s trait and nothing that is no user', function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $role = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);

    $plain = new class extends Authenticatable
    {
        protected $table = 'users';

        protected $guarded = [];
    };
    $plain->fill(['name' => 'P', 'email' => 'plain@example.test'])->save();
    $plain->setRelation('roles', new Collection([$role]));

    // Its own roles() gives spatie's roles, the named one among them, and that is not enough.
    $own = OwnRolesUser::create(['name' => 'O', 'email' => 'own@example.test']);
    $own->roles()->attach($role);
    $own = $own->fresh();

    expect($own->roles()->pluck('name')->all())->toBe(['super_admin'])
        ->and(SuperAdmin::holds($own))->toBeFalse()
        ->and(Gate::forUser($own)->allows('nobody-defined'))->toBeFalse()
        ->and(SuperAdmin::holds($plain))->toBeFalse()
        ->and(Gate::forUser($plain)->allows('nobody-defined'))->toBeFalse()
        ->and(SuperAdmin::holds(null))->toBeFalse()
        ->and(Gate::allows('nobody-defined'))->toBeFalse()
        ->and(SuperAdmin::holds('super_admin'))->toBeFalse()
        ->and(SuperAdmin::holds((object) ['roles' => new Collection([$role])]))->toBeFalse();
});

it('compares the stored name of a role of spatie\'s, and nothing that only looks like one', function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $role = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
    $editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $thing = Thing::create(['name' => 'super_admin']);

    $renaming = new class extends Role
    {
        public function getNameAttribute(): string
        {
            return 'super_admin';
        }
    };
    $renamed = $renaming->newQuery()->findOrFail($editor->getKey());

    // A role that was read without its name is no match and no exception.
    Model::preventAccessingMissingAttributes();
    $nameless = Role::query()->select(['id', 'guard_name'])->findOrFail($role->getKey());

    $user = finProtectorHolder();
    $user->setRelation('roles', new Collection([$thing, $renamed, $nameless]));

    expect(SuperAdmin::isRole($role))->toBeTrue()
        ->and(SuperAdmin::isRole($editor))->toBeFalse()
        ->and(SuperAdmin::isRole($thing))->toBeFalse()
        ->and($renamed->name)->toBe('super_admin')
        ->and(SuperAdmin::isRole($renamed))->toBeFalse()
        ->and(SuperAdmin::isRole($nameless))->toBeFalse()
        ->and(SuperAdmin::isRole(null))->toBeFalse()
        ->and(SuperAdmin::holds($user))->toBeFalse()
        ->and(SuperAdmin::isName('super_admin'))->toBeTrue()
        ->and(SuperAdmin::isName('Super_Admin'))->toBeFalse()
        ->and(SuperAdmin::isName('super_admin '))->toBeFalse()
        ->and(SuperAdmin::isName(null))->toBeFalse()
        ->and(SuperAdmin::isName(true))->toBeFalse()
        ->and(SuperAdmin::isName(['super_admin']))->toBeFalse();

    config()->set('fin-protector.super_admin.role', '100');

    expect(SuperAdmin::isName('100'))->toBeTrue()
        ->and(SuperAdmin::isName(100))->toBeFalse()
        ->and(SuperAdmin::isName('1e2'))->toBeFalse();
});

it('gives nobody anything while no role is named, as after an update from 0.1', function (Closure $write, string $held): void {
    // The user holds a role of the name a careless reading would take.
    $user = finProtectorHolder($held);
    $write();

    expect(SuperAdmin::configured())->toBeNull()
        ->and(SuperAdmin::role())->toBeNull()
        ->and(SuperAdmin::isName($held))->toBeFalse()
        ->and(SuperAdmin::isName(null))->toBeFalse()
        ->and(SuperAdmin::isRole($user->roles()->first()))->toBeFalse()
        ->and(SuperAdmin::holds($user))->toBeFalse()
        ->and($user->can('nobody-defined'))->toBeFalse();
})->with([
    'as shipped' => [static fn () => null, 'super_admin'],
    'a config published from 0.1, without the key' => [static fn () => config()->set('fin-protector', array_diff_key(config('fin-protector'), ['super_admin' => true])), 'super_admin'],
    'an empty text' => [static fn () => config()->set('fin-protector.super_admin.role', ''), ''],
    'blanks' => [static fn () => config()->set('fin-protector.super_admin.role', '  '), '  '],
    'a list' => [static fn () => config()->set('fin-protector.super_admin.role', ['super_admin']), 'super_admin'],
    'a number' => [static fn () => config()->set('fin-protector.super_admin.role', 1), '1'],
    'true' => [static fn () => config()->set('fin-protector.super_admin.role', true), '1'],
]);

it('gives nobody anything while spatie\'s teams are on', function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $user = finProtectorHolder('super_admin')->load('roles');
    $role = $user->roles->first();

    expect(SuperAdmin::holds($user))->toBeTrue();

    app(PermissionRegistrar::class)->teams = true;

    expect(SuperAdmin::configured())->toBe('super_admin')
        ->and(SuperAdmin::role())->toBeNull()
        ->and(SuperAdmin::isName('super_admin'))->toBeFalse()
        ->and(SuperAdmin::isRole($role))->toBeFalse()
        ->and(SuperAdmin::holds($user))->toBeFalse()
        ->and($user->can('nobody-defined'))->toBeFalse();

    app(PermissionRegistrar::class)->teams = false;

    expect(SuperAdmin::holds($user))->toBeTrue();
});

it('asks the database for nothing while no role is named, and once per user where one is', function (): void {
    $user = finProtectorHolder('super_admin');
    finProtectorHolder('editor');

    DB::enableQueryLog();

    expect(SuperAdmin::holds($user))->toBeFalse()
        ->and(DB::getQueryLog())->toBe([])
        ->and($user->relationLoaded('roles'))->toBeFalse();

    config()->set('fin-protector.super_admin.role', 'super_admin');

    expect(SuperAdmin::holds($user))->toBeTrue()
        ->and(DB::getQueryLog())->toHaveCount(1)
        ->and(DB::getQueryLog()[0]['query'])->toStartWith('select')
        ->and(SuperAdmin::holds($user))->toBeTrue()
        ->and(DB::getQueryLog())->toHaveCount(1);

    // A user read in a list is one whose relations Laravel refuses to load on their own.
    Model::preventLazyLoading();
    [$first, $second] = User::query()->orderBy('id')->get()->all();

    expect(SuperAdmin::holds($first))->toBeTrue()
        ->and(SuperAdmin::holds($second))->toBeFalse();
});

it('asks for the one who is signed in on the panel\'s guard', function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $superAdmin = finProtectorHolder('super_admin');

    $this->usesPanel('office');
    expect(SuperAdmin::isSignedIn())->toBeFalse();

    // Signed in on the app's guard is not signed in on this panel.
    $this->actingAs($superAdmin, 'web');
    expect(SuperAdmin::isSignedIn())->toBeFalse();

    $this->usesPanel('office', finProtectorHolder('editor'));
    expect(SuperAdmin::isSignedIn())->toBeFalse();

    $this->usesPanel('office', $superAdmin);
    expect(SuperAdmin::isSignedIn())->toBeTrue();

    config()->set('fin-protector.super_admin.role', null);
    expect(SuperAdmin::isSignedIn())->toBeFalse();
});

it('stands before a callback of the app\'s own, which a super admin therefore never reaches', function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $asked = [];

    Gate::before(static function (User $user) use (&$asked): bool {
        $asked[] = $user->getKey();

        return false;
    });

    $superAdmin = finProtectorHolder('super_admin');
    $editor = finProtectorHolder('editor');

    expect($superAdmin->can('nobody-defined'))->toBeTrue()
        ->and($asked)->toBe([])
        ->and($editor->can('nobody-defined'))->toBeFalse()
        ->and($asked)->toBe([$editor->getKey()]);
});

it('puts one callback on the Gate, however many panels boot', function (): void {
    expect(finProtectorGateCallbacks())->toHaveCount(1);

    Filament::getPanel('admin')->boot();
    Filament::getPanel('office')->boot();
    app()->make(GateContract::class);

    expect(finProtectorGateCallbacks())->toHaveCount(1);
});

it('goes by the roles the user object carries, so an object without them is no super admin', function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $user = finProtectorHolder('super_admin');

    expect($user->can('nobody-defined'))->toBeTrue();

    $user->setRelation('roles', new Collection);

    expect($user->can('nobody-defined'))->toBeFalse()
        ->and($user->fresh()->can('nobody-defined'))->toBeTrue();
});

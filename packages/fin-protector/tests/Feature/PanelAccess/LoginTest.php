<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Registry\PanelAccess;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Recorder;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Who the trait lets into a panel, asked the way a browser asks: the login
 * form is posted, then a page inside is opened. front is on the default
 * guard, back-desk on a guard of its own, and one user model serves both.
 */
it('lets in, over a posted login and a page inside, who holds the box on the panel\'s guard, and nobody else', function (string $path, string $guard, array $held, bool $in): void {
    $user = $this->member($held);

    expect($this->enter($path, $guard, $user))->toBe($in ? [true, 200] : [false, 302]);
})->with([
    'front, with the box' => ['/front', 'web', ['web' => ['front-panel.access']], true],
    'front, with another box' => ['/front', 'web', ['web' => ['something.else']], false],
    'front, no role at all' => ['/front', 'web', [], false],
    'front, the row on the other guard' => ['/front', 'web', ['backoffice' => ['front-panel.access']], false],
    'front, the other panel\'s box' => ['/front', 'web', ['backoffice' => ['back-desk-panel.access']], false],
    'front, the default panel\'s box' => ['/front', 'web', ['web' => ['admin-panel.access']], false],
    'back, with the box on its guard' => ['/back', 'backoffice', ['backoffice' => ['back-desk-panel.access']], true],
    'back, the row on the default guard' => ['/back', 'backoffice', ['web' => ['back-desk-panel.access']], false],
    'back, with another box' => ['/back', 'backoffice', ['backoffice' => ['something.else']], false],
    'back, no role at all' => ['/back', 'backoffice', [], false],
    'back, the front panel\'s box' => ['/back', 'backoffice', ['web' => ['front-panel.access']], false],
]);

it('answers a no where the row does not exist at all, and throws nothing', function (string $path, string $guard): void {
    $user = $this->member();

    expect(Permission::count())->toBe(0)
        ->and($this->enter($path, $guard, $user))->toBe([false, 302])
        ->and($user->canAccessPanel(Filament::getPanel('front')))->toBeFalse()
        ->and($user->hasPanelPermission(Filament::getPanel('back-desk')))->toBeFalse();
})->with([
    'the default guard\'s panel' => ['/front', 'web'],
    'the second guard\'s panel' => ['/back', 'backoffice'],
]);

it('lets in a user who was given the permission directly, on the panel\'s guard alone', function (): void {
    $direct = $this->member();
    $direct->givePermissionTo(Permission::findOrCreate('front-panel.access', 'web'));
    $other = $this->member();
    $other->permissions()->attach(Permission::findOrCreate('front-panel.access', 'backoffice'));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($this->enter('/front', 'web', $direct))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $other))->toBe([false, 302]);
});

it('lets a super admin in by the Gate, on either guard, whichever guard the role is on', function (string $roleGuard, string $path, string $guard): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $user = $this->member();
    $user->roles()->attach(Role::create(['name' => 'super_admin', 'guard_name' => $roleGuard]));

    expect($this->enter($path, $guard, $user))->toBe([true, 200]);
})->with([
    'the role on web, the panel on web' => ['web', '/front', 'web'],
    'the role on web, the panel on backoffice' => ['web', '/back', 'backoffice'],
    'the role on backoffice, the panel on web' => ['backoffice', '/front', 'web'],
    'the role on backoffice, the panel on backoffice' => ['backoffice', '/back', 'backoffice'],
]);

it('lets nobody in by a role of the super admin\'s name while the config names no such role', function (): void {
    $user = $this->member();
    $user->roles()->attach(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));

    expect(config('fin-protector.super_admin.role'))->toBeNull()
        ->and($this->enter('/front', 'web', $user))->toBe([false, 302]);
});

it('answers 403 on the next page inside once the box is gone', function (): void {
    $user = $this->member(['web' => ['front-panel.access']]);

    expect($this->enter('/front', 'web', $user))->toBe([true, 200]);

    $user->roles->first()->revokePermissionTo('front-panel.access');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->nextRequest()->get('/front')->assertForbidden();
});

it('proves nothing by a user who is only acted as: the page asks the trait all the same', function (): void {
    $holder = $this->member(['web' => ['front-panel.access']]);
    $other = $this->member(['web' => ['something.else']]);

    $this->nextRequest()->actingAs($other, 'web')->get('/front')->assertForbidden();
    $this->nextRequest()->actingAs($holder, 'web')->get('/front')->assertOk();
});

it('asks on the panel\'s guard and not on the app\'s default guard, at the login as on a page', function (): void {
    $this->usesModel(Recorder::class);
    Recorder::$asked = [];

    $user = $this->member(['backoffice' => ['back-desk-panel.access']]);

    expect($this->enter('/back', 'backoffice', $user))->toBe([true, 200])
        ->and(array_values(array_unique(Recorder::$asked)))->toBe([
            // The login page is a guest page: the app's default guard is still web there, and the panel's guard is asked all the same.
            'Login::isUserAllowedToAccessPanel | panel=back-desk | default=web | answer=true',
            'Authenticate::authenticate | panel=back-desk | default=backoffice | answer=true',
        ]);

    Recorder::$asked = [];
});

it('answers the same by each way of asking for a row on the second guard', function (): void {
    $user = $this->member(['backoffice' => ['back-desk-panel.access']]);
    $panel = Filament::getPanel('back-desk');

    expect(config('auth.defaults.guard'))->toBe('web')
        ->and($user->can('back-desk-panel.access'))->toBeFalse()
        ->and($user->can('back-desk-panel.access', 'backoffice'))->toBeTrue()
        ->and(Gate::forUser($user)->check('back-desk-panel.access', ['backoffice']))->toBeTrue()
        ->and($user->canAccessPanel($panel))->toBeTrue()
        ->and($user->hasPanelPermission($panel))->toBeTrue()
        ->and($user->panelPermissionKey($panel))->toBe('back-desk-panel.access')
        ->and($user->canAccessPanel(Filament::getPanel('front')))->toBeFalse()
        ->and($user->panelPermissionKey(Filament::getPanel('front')))->toBe('front-panel.access');
});

it('lets in nobody who is no user the Gate can ask', function (): void {
    $access = app(PanelAccess::class);
    $panel = Filament::getPanel('front');

    expect($access->allows(null, $panel))->toBeFalse()
        ->and($access->allows('front-panel.access', $panel))->toBeFalse()
        ->and($access->allows(new stdClass, $panel))->toBeFalse()
        ->and($access->allows(new User, $panel))->toBeFalse();
});

<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * What each setting of a panel does to the login and to a page inside. No
 * setting but false opens a panel, and a setting that cannot be read closes
 * nothing that was shut.
 */
it('asks for a pinned key exactly as written, by the config and by the plugin', function (string $by, string $pinned): void {
    $by === 'option'
        ? $this->frontOption($pinned)
        : config()->set('fin-protector.panels', ['front' => ['access' => $pinned]]);

    $holder = $this->member(['web' => [$pinned]]);
    $builtOnly = $this->member(['web' => ['front-panel.access']]);

    expect($this->enter('/front', 'web', $holder))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $builtOnly))->toBe([false, 302])
        ->and(Permission::where('name', $pinned)->where('guard_name', 'web')->count())->toBe(1);
})->with([
    'the config, a key in another package\'s form' => ['config', 'View:FrontPanel'],
    'the config, capitals and a blank' => ['config', 'Access Front Panel'],
    'the plugin, a plain name' => ['option', 'open-front'],
    'the plugin, a key in another package\'s form' => ['option', 'View:FrontPanel'],
]);

it('lets the plugin\'s key win over the config\'s, also over a config that says false', function (mixed $configured): void {
    config()->set('fin-protector.panels', ['front' => ['access' => $configured]]);
    $this->frontOption('by-option');

    $holder = $this->member(['web' => ['by-option']]);
    $other = $this->member(is_string($configured) ? ['web' => [$configured]] : []);

    expect($this->enter('/front', 'web', $holder))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $other))->toBe([false, 302]);
})->with([
    'a key in the config' => ['by-config'],
    'false in the config' => [false],
]);

it('opens a panel set to false to everyone who can sign in on its guard, and no other panel with it', function (string $by): void {
    $by === 'option'
        ? $this->frontOption(false)
        : config()->set('fin-protector.panels', ['front' => ['access' => false]]);

    $nobody = $this->member();

    expect($this->enter('/front', 'web', $nobody))->toBe([true, 200])
        ->and($this->enter('/back', 'backoffice', $this->member()))->toBe([false, 302])
        ->and($nobody->panelPermissionKey(Filament::getPanel('front')))->toBeNull()
        ->and($nobody->hasPanelPermission(Filament::getPanel('front')))->toBeTrue();
})->with([
    'by the config' => ['config'],
    'by the plugin' => ['option'],
]);

it('never opens a panel by a setting it cannot read: the built key is asked', function (mixed $panels): void {
    config()->set('fin-protector.panels', $panels);

    expect($this->enter('/front', 'web', $this->member()))->toBe([false, 302])
        ->and($this->enter('/front', 'web', $this->member(['web' => ['front-panel.access']])))->toBe([true, 200]);
})->with([
    'true' => [['front' => ['access' => true]]],
    'a number' => [['front' => ['access' => 0]]],
    'a list' => [['front' => ['access' => []]]],
    'false in the entry\'s place' => [['front' => false]],
    'a misspelt field' => [['front' => ['acess' => false]]],
    'the block is false' => [false],
    'the block is true' => [true],
]);

it('lets nobody in by a pinned key of digits, although a row with that id is held', function (string $by): void {
    $holder = $this->member(['web' => ['something.else']]);
    $id = (string) Permission::where('name', 'something.else')->value('id');

    $by === 'option'
        ? $this->frontOption($id)
        : config()->set('fin-protector.panels', ['front' => ['access' => $id]]);

    // spatie reads a number as a row's id: asked as written, the key would be that row and the holder would be let in.
    expect($holder->checkPermissionTo((int) $id, 'web'))->toBeTrue()
        ->and($this->enter('/front', 'web', $holder))->toBe([false, 302])
        ->and($holder->panelPermissionKey(Filament::getPanel('front')))->toBeNull()
        ->and($holder->hasPanelPermission(Filament::getPanel('front')))->toBeFalse();
})->with([
    'by the config' => ['config'],
    'by the plugin' => ['option'],
]);

it('lets nobody in by a pinned key that is empty, and a row with the closed name is held by nobody the editor made', function (): void {
    config()->set('fin-protector.panels', ['front' => ['access' => '']]);

    $user = $this->member(['web' => ['front-panel.access', 'something.else']]);

    expect($this->enter('/front', 'web', $user))->toBe([false, 302])
        ->and(DB::table('permissions')->where('name', 'like', 'Filament%')->count())->toBe(0);
});

it('lets a super admin into a panel that is closed by a key that cannot be a name', function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');
    config()->set('fin-protector.panels', ['front' => ['access' => '123']]);

    $user = $this->member();
    $user->roles()->attach(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($this->enter('/front', 'web', $user))->toBe([true, 200]);
});

it('still asks a panel that is left out under exclude_panels for its key', function (): void {
    config()->set('fin-protector.exclude_panels', ['front']);

    expect($this->enter('/front', 'web', $this->member()))->toBe([false, 302])
        ->and($this->enter('/front', 'web', $this->member(['web' => ['front-panel.access']])))->toBe([true, 200]);
});

it('asks a panel without the plugin for its key as one with it', function (): void {
    config()->set('fin-protector.panels', ['back-desk' => ['access' => 'open-back']]);

    expect($this->enter('/back', 'backoffice', $this->member(['backoffice' => ['open-back']])))->toBe([true, 200])
        ->and($this->enter('/back', 'backoffice', $this->member(['backoffice' => ['back-desk-panel.access']])))->toBe([false, 302])
        ->and($this->enter('/back', 'backoffice', $this->member(['web' => ['open-back']])))->toBe([false, 302]);
});

it('builds the key from the key settings of the day, so a holder of the old key is out after the settings change', function (): void {
    $user = $this->member(['web' => ['front-panel.access']]);

    expect($this->enter('/front', 'web', $user))->toBe([true, 200]);

    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal']);

    $this->nextRequest()->get('/front')->assertForbidden();

    expect($this->enter('/front', 'web', $this->member(['web' => ['Access:FrontPanel']])))->toBe([true, 200]);
});

<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\PanelReading;
use FinityLabs\FinProtector\Generator\RowPlanner;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * A row whose name is the panel's key in another spelling. A database may
 * answer with it when it is asked for the key: MySQL does for another case
 * and for an accent, and under some collations for a trailing blank. The
 * name is compared again in PHP, so such a row opens nothing and is no
 * holder. The gates run this file on MySQL as well.
 */
it('opens no panel by a row stored in another spelling, and counts its role as no holder', function (string $stored): void {
    $role = Role::create(['name' => 'spelt', 'guard_name' => 'web']);
    $id = DB::table('permissions')->insertGetId(['name' => $stored, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $role->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $user = $this->member();
    $user->roles()->attach($role);

    $entered = $this->enter('/front', 'web', $user);
    $said = array_values(array_filter(array_map(
        static fn (CheckFinding $finding): ?string => $finding->subject === 'front' ? $finding->type->value : null,
        $this->nextRequest()->app->make(PanelReading::class)->people(app(RowPlanner::class)->plan(null)),
    )));

    expect($entered)->toBe([false, 302])
        ->and($said)->toBe(['panel-unheld'])
        ->and(DB::table('permissions')->where('id', $id)->value('name'))->toBe($stored);
})->with([
    'another case' => ['Front-Panel.Access'],
    'an accent' => ['frönt-panel.access'],
    'a trailing blank' => ['front-panel.access '],
]);

it('opens the panel by the row in the key\'s own spelling, beside one in another', function (): void {
    $user = $this->member(['web' => ['front-panel.access']]);

    if (DB::connection()->getDriverName() === 'sqlite') {
        // SQLite keeps the two apart. A database that takes them for one name has no room for the second row.
        DB::table('permissions')->insert(['name' => 'Front-Panel.Access', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    $said = array_filter(
        $this->nextRequest()->app->make(PanelReading::class)->people(app(RowPlanner::class)->plan(null)),
        static fn (CheckFinding $finding): bool => $finding->subject === 'front',
    );

    expect($this->enter('/front', 'web', $user))->toBe([true, 200])
        ->and($said)->toBe([]);
});

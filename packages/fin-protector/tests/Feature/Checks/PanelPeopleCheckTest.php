<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\Asked;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * What fin-protector:check prints of the people a panel's access permission
 * concerns, and when it asks a user at all. Two panels: desk on web, counter
 * on a guard of its own. Both guards' users are of one model, whose own
 * rule lets everyone in and counts how often it was asked.
 */
beforeEach(function (): void {
    Process::fake();
    Asked::$times = 0;

    foreach (array_keys((array) config('auth.providers')) as $provider) {
        config()->set('auth.providers.'.$provider.'.model', Asked::class);
    }

    config()->set('fin-protector.panels', []);
});

/**
 * Three users, and a role that holds the desk's row and has one of them.
 */
function finProtectorPanelPeople(): void
{
    finProtectorRowsInPlace();

    $role = Role::create(['name' => 'desk clerk', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findByName('desk-panel.access', 'web'));

    foreach (['One', 'Two', 'Three'] as $name) {
        $user = Asked::query()->create(['name' => $name, 'email' => $name.'@example.test']);

        if ($name === 'One') {
            $user->roles()->attach($role);
        }
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();
    FinProtector::forget();
}

/**
 * The statements a run sends that read the users, or a panel's row.
 *
 * @return list<string>
 */
function finProtectorPanelStatements(Closure $run): array
{
    $statements = [];

    DB::listen(function ($query) use (&$statements): void {
        if (preg_match('/\busers\b|panel\.access/', $query->sql.' '.implode(' ', array_map('strval', $query->bindings))) === 1) {
            $statements[] = $query->sql;
        }
    });

    $run();

    return $statements;
}

it('prints who would be refused and which row no role holds, and hands the count to a machine', function (): void {
    finProtectorPanelPeople();

    [$exit, $lines] = finProtectorCheck();
    $warnings = array_values(array_filter($lines, static fn (string $line): bool => str_contains($line, 'users who get in today')));
    $object = json_decode(finProtectorCheck(['--json' => true])[2], true, flags: JSON_THROW_ON_ERROR);
    $counted = array_values(array_filter($object['findings'], static fn (array $finding): bool => $finding['count'] !== null));

    expect($exit)->toBe(0)
        ->and($warnings)->toBe([
            'Warning counter no role holds counter-panel.access: once it is asked for, only a super admin, or a user who was given it directly, can open the panel; 3 of the 3 users who get in today would be refused: tick its box on the roles that open the panel, on the Roles screen',
            'Warning desk 2 of the 3 users who get in today would be refused once desk-panel.access is asked for: tick its box on their roles, on the Roles screen, before the user model asks for it',
        ])
        ->and(array_map(static fn (array $finding): array => [$finding['level'], $finding['type'], $finding['subject'], $finding['guard'], $finding['count']], $counted))->toBe([
            ['warning', 'panel-unheld', 'counter', 'counter', 3],
            ['warning', 'users-refused', 'desk', 'web', 2],
        ])
        ->and(finProtectorCheck(['--strict' => true])[0])->toBe(1);
});

it('takes each of the two by its type and the panel\'s id on the accept list', function (): void {
    finProtectorPanelPeople();
    config()->set('fin-protector.check.accept', [
        'panel-unheld' => ['counter'],
        'users-refused' => ['desk'],
        'not-enforced' => ['counter', 'desk'],
    ]);

    [$exit, $lines] = finProtectorCheck(['--strict' => true]);

    expect($exit)->toBe(0)
        ->and(end($lines))->toEndWith('4 accepted.');
});

it('asks no user and reads no panel\'s row while every panel asks for nothing', function (): void {
    finProtectorPanelPeople();
    config()->set('fin-protector.panels', ['desk' => ['access' => false], 'counter' => ['access' => false]]);
    FinProtector::forget();

    $statements = finProtectorPanelStatements(static fn (): array => finProtectorCheck());

    expect($statements)->toBe([])
        ->and(Asked::$times)->toBe(0);
});

it('asks every user once for each panel in a check, and reads the users in two statements', function (): void {
    finProtectorPanelPeople();

    $statements = finProtectorPanelStatements(static fn (): array => finProtectorCheck());
    $ofUsers = array_values(array_filter($statements, static fn (string $sql): bool => preg_match('/from ["`]users["`]/', $sql) === 1));

    expect(Asked::$times)->toBe(6)
        ->and($ofUsers)->toHaveCount(2)
        ->and($ofUsers[0])->toContain('count(*)');
});

it('never asks a user in a run of the generator, whose closing line counts what is still open', function (array $parameters, string $closing): void {
    finProtectorPanelPeople();

    $statements = finProtectorPanelStatements(function () use ($parameters, &$lines): void {
        [, $lines] = finProtectorGenerate($parameters);
    });

    expect(Asked::$times)->toBe(0)
        ->and(array_filter($statements, static fn (string $sql): bool => preg_match('/from ["`]users["`]/', $sql) === 1))->toBe([])
        ->and(end($lines))->toBe($closing);
})->with([
    'a dry run' => [['--dry-run' => true], 'A run would leave open: 0 errors, 2 warnings.'],
    'a real run' => [[], 'Still open: 0 errors, 2 warnings. Run php artisan fin-protector:check.'],
    'a dry run of the rows, which has no such line' => [['--rows' => true, '--dry-run' => true], 'No rows to create.'],
]);

it('says nothing of people where the roles cannot be read, and says why the rows were skipped', function (): void {
    finProtectorPanelPeople();
    Schema::drop('role_has_permissions');

    $object = json_decode(finProtectorCheck(['--json' => true])[2], true, flags: JSON_THROW_ON_ERROR);

    expect(array_column($object['skipped'], 'part'))->toBe(['rows'])
        ->and(array_filter($object['findings'], static fn (array $finding): bool => in_array($finding['type'], ['panel-unheld', 'users-refused'], true)))->toBe([])
        ->and(array_values(array_unique(array_column(array_filter($object['findings'], static fn (array $finding): bool => $finding['level'] === 'warning'), 'type'))))->toBe(['not-enforced']);
});

<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\PanelReading;
use FinityLabs\FinProtector\Checks\RowReading;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\RowPlan;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\Elsewhere;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\LeavesTransactionOpen;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\NeedsRequest;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\NoInterface;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\OwnRule;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\RuleWithoutInterface;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\Scoped;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\Tenanted;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\TenantedWithTrait;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\Throws;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\Writes;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\WritesThenThrows;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * What the check says of the panels from the database: whether a role holds
 * a panel's row, and how many of the users who get in today the permission
 * would refuse. Four panels: admin, staff and front on web, back-desk on
 * backoffice, and one user model for both guards.
 */
const FIN_PROTECTOR_PANEL_KEYS = [
    'web' => ['admin-panel.access', 'staff-panel.access', 'front-panel.access'],
    'backoffice' => ['back-desk-panel.access'],
];

/**
 * What people() says, as type, panel, text and count. The row of every key
 * the editor offers is put in place first.
 *
 * @return list<array{0: string, 1: string, 2: string, 3: int|null}>
 */
function finProtectorPeople(): array
{
    finProtectorRowsInPlace();
    test()->nextRequest();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return array_map(
        static fn (CheckFinding $finding): array => [$finding->type->value, $finding->subject, $finding->text, $finding->count],
        app(PanelReading::class)->people(app(RowPlanner::class)->plan(null)),
    );
}

/**
 * A role on each guard that holds that guard's panel keys but the ones
 * named, so that only the named panels are without a holder.
 *
 * @param  list<string>  $but
 */
function finProtectorPanelsHeld(array $but = []): void
{
    foreach (FIN_PROTECTOR_PANEL_KEYS as $guard => $keys) {
        $role = Role::create(['name' => 'holder', 'guard_name' => $guard]);

        foreach (array_diff($keys, $but) as $key) {
            $role->givePermissionTo(Permission::findOrCreate($key, $guard));
        }
    }
}

it('says nothing where the user model asks and a role holds every panel\'s row', function (): void {
    finProtectorPanelsHeld();
    $this->member();

    expect(finProtectorPeople())->toBe([]);
});

it('warns of a panel whose row no role holds, where the user model already asks', function (): void {
    finProtectorPanelsHeld(but: ['staff-panel.access']);
    $this->member();

    expect(finProtectorPeople())->toBe([
        ['panel-unheld', 'staff', 'no role holds staff-panel.access: only a super admin, or a user who was given it directly, can open the panel', null],
    ]);
});

it('says nothing of a row no role holds while the app has no user', function (): void {
    expect(finProtectorPeople())->toBe([]);
});

it('counts the users who get in today and would be refused, and neither a super admin nor a user given the permission directly', function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');
    $this->usesModel(OwnRule::class);
    finProtectorPanelsHeld();

    $this->member(['web' => ['admin-panel.access']], 'Holds it by a role');
    $this->member([], 'Super admin')->roles()->attach(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
    $this->member([], 'Holds it directly')->givePermissionTo('admin-panel.access');
    $this->member([], 'Holds nothing');
    $this->member(['web' => ['staff-panel.access']], 'Holds another panel\'s');
    // Today's rule lets this one in nowhere, so the permission takes nothing from them. The super admin passes on both guards.
    OwnRule::query()->create(['name' => 'Refused today', 'email' => 'someone@elsewhere.test']);

    $people = finProtectorPeople();

    expect($people[0])->toBe(['users-refused', 'admin', '2 of the 5 users who get in today would be refused once admin-panel.access is asked for', 2])
        ->and($people[1])->toBe(['users-refused', 'staff', '3 of the 5 users who get in today would be refused once staff-panel.access is asked for', 3])
        ->and($people[2])->toBe(['users-refused', 'front', '4 of the 5 users who get in today would be refused once front-panel.access is asked for', 4])
        ->and($people[3])->toBe(['users-refused', 'back-desk', '4 of the 5 users who get in today would be refused once back-desk-panel.access is asked for', 4])
        ->and($people)->toHaveCount(4);
});

it('says of a row no role holds how many would be refused, in the same finding', function (): void {
    $this->usesModel(OwnRule::class);
    finProtectorPanelsHeld(but: ['admin-panel.access']);
    $this->member(['web' => ['staff-panel.access', 'front-panel.access'], 'backoffice' => ['back-desk-panel.access']]);

    expect(finProtectorPeople())->toBe([
        ['panel-unheld', 'admin', 'no role holds admin-panel.access: once it is asked for, only a super admin, or a user who was given it directly, can open the panel; 1 of the 1 user who gets in today would be refused', 1],
    ]);
});

it('says nothing of users where everyone who gets in today holds the row', function (): void {
    $this->usesModel(OwnRule::class);
    finProtectorPanelsHeld();
    $this->member(FIN_PROTECTOR_PANEL_KEYS);
    $this->member(FIN_PROTECTOR_PANEL_KEYS);

    expect(finProtectorPeople())->toBe([]);
});

it('takes a row on the other guard for nothing, with one user model for two guards', function (): void {
    $this->usesModel(OwnRule::class);
    finProtectorPanelsHeld();
    $this->member(['web' => [...FIN_PROTECTOR_PANEL_KEYS['web'], 'back-desk-panel.access']]);

    expect(finProtectorPeople())->toBe([
        ['users-refused', 'back-desk', '1 of the 1 user who gets in today would be refused once back-desk-panel.access is asked for', 1],
    ]);
});

it('calls a panel unheld whose key a role holds on the other guard alone', function (): void {
    $this->usesModel(OwnRule::class);
    finProtectorPanelsHeld(['back-desk-panel.access']);
    Role::findByName('holder', 'web')->givePermissionTo(Permission::findOrCreate('back-desk-panel.access', 'web'));
    $this->member(['web' => FIN_PROTECTOR_PANEL_KEYS['web']]);

    expect(finProtectorPeople())->toBe([
        ['panel-unheld', 'back-desk', 'no role holds back-desk-panel.access: once it is asked for, only a super admin, or a user who was given it directly, can open the panel; 1 of the 1 user who gets in today would be refused', 1],
    ]);
});

it('reads each user model once for all its panels, in one pass', function (): void {
    $this->usesModel(OwnRule::class);
    finProtectorPanelsHeld();
    $this->member();
    $this->member();
    $this->member();
    finProtectorRowsInPlace();
    $this->nextRequest();

    $statements = $pivots = [];
    DB::listen(function ($query) use (&$statements, &$pivots): void {
        if (str_contains($query->sql, 'from "users"') || str_contains($query->sql, 'from `users`')) {
            $statements[] = $query->sql;
        }

        if (str_contains($query->sql, 'model_has_')) {
            $pivots[] = $query->sql;
        }
    });

    $people = app(PanelReading::class)->people(app(RowPlanner::class)->plan(null));

    expect($people)->toHaveCount(4)
        ->and($statements)->toHaveCount(2)
        ->and($statements[0])->toContain('count(*)')
        ->and($statements[1])->toContain('limit '.PanelReading::CHUNK)
        // The roles and the direct permissions of the three users come with them, in one statement each.
        ->and($pivots)->toHaveCount(2);
});

it('keeps the model\'s global scopes on, as a login does', function (): void {
    $this->usesModel(Scoped::class);
    finProtectorPanelsHeld();
    // The hidden user is the first by id and holds every row: a pass without the scope would ask it in place of one of the two who are found.
    $this->member(FIN_PROTECTOR_PANEL_KEYS, 'Hidden');
    $this->member([], 'Seen');
    $this->member([], 'Seen too');

    expect(finProtectorPeople()[0])->toBe(['users-refused', 'admin', '2 of the 2 users who get in today would be refused once admin-panel.access is asked for', 2]);
});

it('keeps nothing a user model\'s method writes, and is not kept going by the users it adds', function (): void {
    $this->usesModel(Writes::class);
    finProtectorPanelsHeld();
    $this->member();
    $this->member();

    $people = finProtectorPeople();

    expect($people[0])->toBe(['users-refused', 'admin', '2 of the 2 users who get in today would be refused once admin-panel.access is asked for', 2])
        ->and(DB::table('users')->count())->toBe(2)
        ->and(DB::table('users')->whereNotNull('remember_token')->count())->toBe(0);
});

it('leaves the transaction level as it found it', function (): void {
    $this->usesModel(Writes::class);
    finProtectorPanelsHeld();
    $this->member();

    $before = DB::transactionLevel();
    finProtectorPeople();

    expect(DB::transactionLevel())->toBe($before);
});

it('leaves the transaction level as it found it after a check, where a method begins a transaction and leaves it open', function (array $names, string $said): void {
    Process::fake();
    $this->usesModel(LeavesTransactionOpen::class);
    finProtectorPanelsHeld();

    foreach ($names as $name) {
        $this->member([], $name);
    }

    finProtectorRowsInPlace();
    $this->nextRequest();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $before = DB::transactionLevel();
    $levels = [];

    Event::listen(TransactionRolledBack::class, function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    });

    [, $lines] = finProtectorCheck();

    // The transaction each question left open is gone with the chunk's: every rollback goes to the level the check found, also the one after a throw.
    expect(DB::transactionLevel())->toBe($before)
        ->and(array_values(array_unique($levels)))->toBe([$before])
        ->and(implode("\n", $lines))->toContain($said)
        ->and(DB::table('users')->count())->toBe(count($names));
})->with([
    'and returns' => [['Fine', 'Fine'], '2 of the 2 users who get in today would be refused once admin-panel.access is asked for'],
    'and throws' => [['Fine', 'Boom'], '1 of the 1 user who gets in today would be refused once admin-panel.access is asked for; 1 could not be asked, canAccessPanel() threw'],
]);

it('counts a user whose method throws as not asked, and says how many', function (): void {
    $this->usesModel(Throws::class);
    finProtectorPanelsHeld();
    $this->member(FIN_PROTECTOR_PANEL_KEYS, 'Fine');
    $this->member([], 'Boom');

    $people = finProtectorPeople();

    expect($people)->toHaveCount(4)
        ->and($people[0])->toBe(['users-refused', 'admin', '0 of the 1 user who gets in today would be refused once admin-panel.access is asked for; 1 could not be asked, canAccessPanel() threw', 0]);
});

it('says so where the users cannot be read, and still says which row no role holds', function (): void {
    $this->usesModel(Elsewhere::class);
    finProtectorPanelsHeld(but: ['staff-panel.access']);

    $people = finProtectorPeople();

    expect($people)->toHaveCount(5)
        ->and($people[0][0])->toBe('users-refused')
        ->and($people[0][1])->toBe('admin')
        ->and($people[0][2])->toStartWith('its users could not be counted (')
        ->and($people[0][2])->toEndWith('), so nothing is said of who would be refused once admin-panel.access is asked for')
        ->and($people[0][2])->toContain('users_elsewhere')
        ->and($people[0][3])->toBeNull()
        ->and(array_column($people, 0))->toBe(['users-refused', 'users-refused', 'panel-unheld', 'users-refused', 'users-refused'])
        ->and($people[2][2])->toBe('no role holds staff-panel.access: once it is asked for, only a super admin, or a user who was given it directly, can open the panel');
});

it('counts nobody where Filament never asks the user model', function (string $model): void {
    $this->usesModel($model);
    finProtectorPanelsHeld();
    $this->member();

    expect(finProtectorPeople())->toBe([]);
})->with([
    'the trait without the interface' => [NoInterface::class],
    'a rule of its own without the interface' => [RuleWithoutInterface::class],
]);

it('says that nothing can be said where today\'s rule let none of the users in from the console, and counts nobody as fine', function (): void {
    $this->usesModel(NeedsRequest::class);
    finProtectorPanelsHeld(but: ['staff-panel.access']);
    $user = $this->member();
    $this->member();
    finProtectorRowsInPlace();
    $this->nextRequest();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $found = app(PanelReading::class)->people(app(RowPlanner::class)->plan(null));

    expect(array_map(static fn (CheckFinding $finding): array => [$finding->type->value, $finding->subject], $found))->toBe([
        ['users-refused', 'admin'], ['users-refused', 'staff'], ['panel-unheld', 'staff'], ['users-refused', 'front'], ['users-refused', 'back-desk'],
    ])
        ->and($found[0]->text)->toBe('canAccessPanel() let none of the 2 users in when the check asked it from the console, so nothing is said of who would be refused once admin-panel.access is asked for: a rule that needs a signed-in user or a request cannot be answered there')
        ->and($found[0]->wayOut)->toBe('compare who gets in today with the roles that hold the permission yourself, before the user model asks for it')
        // No number stands where none could be found: a reader of --json does not take it for "nobody".
        ->and(array_map(static fn (CheckFinding $finding): ?int => $finding->count, $found))->toBe([null, null, null, null, null])
        ->and($found[2]->text)->toBe('no role holds staff-panel.access: once it is asked for, only a super admin, or a user who was given it directly, can open the panel')
        // The same rule does let the same user in over a posted login and a page inside.
        ->and($this->enter('/front', 'web', $user))->toBe([true, 200]);
});

it('says so where a global scope hides every user from the console, and still says which row no role holds', function (): void {
    $this->usesModel(Tenanted::class);
    finProtectorPanelsHeld(but: ['staff-panel.access']);
    $this->member();
    $this->member();

    $people = finProtectorPeople();

    expect(array_map(static fn (array $row): array => [$row[0], $row[1]], $people))->toBe([
        ['users-refused', 'admin'], ['users-refused', 'staff'], ['panel-unheld', 'staff'], ['users-refused', 'front'], ['users-refused', 'back-desk'],
    ])
        ->and($people[0])->toBe(['users-refused', 'admin', 'the model\'s own query gives none of its 2 users from the console, where a global scope hides them, so nothing is said of who would be refused once admin-panel.access is asked for', null])
        ->and($people[2])->toBe(['panel-unheld', 'staff', 'no role holds staff-panel.access: once it is asked for, only a super admin, or a user who was given it directly, can open the panel', null]);
});

it('warns of a row no role holds although a global scope hides every user from the console, where the model already asks', function (): void {
    $this->usesModel(TenantedWithTrait::class);
    finProtectorPanelsHeld(but: ['staff-panel.access']);
    $this->member();

    expect(finProtectorPeople())->toBe([
        ['panel-unheld', 'staff', 'no role holds staff-panel.access: only a super admin, or a user who was given it directly, can open the panel', null],
    ]);
});

it('reads the permissions and the users before it begins a transaction, and asks inside one that it rolls back', function (): void {
    $this->usesModel(OwnRule::class);
    finProtectorPanelsHeld();
    $this->member();
    $this->member();
    finProtectorRowsInPlace();
    $this->nextRequest();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $plans = app(RowPlanner::class)->plan(null);
    $order = [];

    DB::listen(function ($query) use (&$order): void {
        $from = static fn (string $table): bool => str_contains($query->sql, 'from "'.$table.'"') || str_contains($query->sql, 'from `'.$table.'`');

        // The users' own permissions come with the users, from the pivot: that is not the reading of the permissions.
        if ($from('permissions') && ! str_contains($query->sql, 'model_has_')) {
            $order[] = 'permissions';
        } elseif ($from('users') && str_contains($query->sql, 'limit '.PanelReading::CHUNK)) {
            $order[] = 'users';
        }
    });
    Event::listen(TransactionBeginning::class, function () use (&$order): void {
        $order[] = 'begin';
    });
    Event::listen(TransactionRolledBack::class, function () use (&$order): void {
        $order[] = 'rollback';
    });

    $people = app(PanelReading::class)->people($plans);

    // What follows the rollback is the look for a holder of each row, outside of any transaction of the pass.
    expect($people)->toHaveCount(4)
        ->and(array_slice($order, 0, 4))->toBe(['permissions', 'users', 'begin', 'rollback'])
        ->and(array_count_values($order)['begin'])->toBe(1);
});

it('takes back at once what a method wrote before it threw, and asks the next question in a new transaction', function (): void {
    $this->usesModel(WritesThenThrows::class);
    finProtectorPanelsHeld();
    $this->member([], 'Fine');
    $this->member([], 'Boom');
    finProtectorRowsInPlace();
    $this->nextRequest();

    $plans = app(RowPlanner::class)->plan(null);
    $level = DB::transactionLevel();
    $begun = $rolledBack = 0;

    Event::listen(TransactionBeginning::class, function () use (&$begun): void {
        $begun++;
    });
    Event::listen(TransactionRolledBack::class, function () use (&$rolledBack): void {
        $rolledBack++;
    });

    $people = app(PanelReading::class)->people($plans);

    // One for the chunk, and one after each of the four questions that threw.
    expect([$begun, $rolledBack])->toBe([5, 5])
        ->and(DB::transactionLevel())->toBe($level)
        ->and(DB::table('users')->whereNotNull('remember_token')->count())->toBe(0)
        ->and($people[0]->text)->toBe('1 of the 1 user who gets in today would be refused once admin-panel.access is asked for; 1 could not be asked, canAccessPanel() threw');
});

it('says nothing of people where the rows could not be read', function (RowsState $state): void {
    $this->usesModel(OwnRule::class);
    $this->member();

    expect(app(PanelReading::class)->people([new RowPlan('web', $state)]))->toBe([])
        ->and(app(PanelReading::class)->people([]))->toBe([]);
})->with([RowsState::NoTables, RowsState::NoDatabase]);

it('says nothing of people for a panel that asks for nothing or whose key cannot be a name', function (): void {
    $this->usesModel(OwnRule::class);
    config()->set('fin-protector.panels', ['admin' => ['access' => false], 'staff' => ['access' => '123']]);
    finProtectorPanelsHeld();
    $this->member(FIN_PROTECTOR_PANEL_KEYS);

    expect(finProtectorPeople())->toBe([]);
});

it('does not call a panel under exclude_panels unheld while a role holds its key', function (): void {
    config()->set('fin-protector.exclude_panels', ['staff']);
    $this->member(['web' => ['staff-panel.access', 'admin-panel.access', 'front-panel.access'], 'backoffice' => ['back-desk-panel.access']]);

    expect(finProtectorPeople())->toBe([]);
});

it('does not call the row of a left-out panel\'s key a row that nothing declares', function (): void {
    config()->set('fin-protector.exclude_panels', ['staff']);
    $this->member(['web' => ['staff-panel.access', 'something.else']]);
    finProtectorRowsInPlace();
    $this->nextRequest();

    $read = app(RowReading::class)->of(app(RowPlanner::class)->plan(null));

    expect($read['web']['undeclared'])->toBe(['something.else' => 1])
        ->and($read['web']['unheld'])->not->toContain('staff-panel.access');
});

it('calls a panel under exclude_panels unheld where no role holds its key', function (): void {
    config()->set('fin-protector.exclude_panels', ['staff']);
    finProtectorPanelsHeld(but: ['staff-panel.access']);
    $this->member();

    expect(finProtectorPeople())->toBe([
        ['panel-unheld', 'staff', 'no role holds staff-panel.access: only a super admin, or a user who was given it directly, can open the panel', null],
    ])
        // The panel has no box to tick, so the way out is the one of the finding that says so.
        ->and(app(PanelReading::class)->people(app(RowPlanner::class)->plan(null))[0]->wayOut)->toBe('take the panel out of exclude_panels, or set its access to false under panels in config/fin-protector.php or in the plugin\'s accessPermission(), so that it asks for no permission');
});

it('names a box to tick for a panel under exclude_panels only where its key has one', function (array $settings, array $waysOut): void {
    $this->usesModel(OwnRule::class);
    config()->set('fin-protector.exclude_panels', ['staff']);
    config()->set($settings);
    $key = $settings['fin-protector.panels']['staff']['access'] ?? 'staff-panel.access';
    Role::create(['name' => 'holder', 'guard_name' => 'web'])->givePermissionTo(Permission::findOrCreate($key, 'web'));
    $this->member();
    finProtectorRowsInPlace();
    $this->nextRequest();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $found = array_values(array_filter(app(PanelReading::class)->people(app(RowPlanner::class)->plan(null)), static fn (CheckFinding $finding): bool => $finding->subject === 'staff'));

    expect(array_map(static fn (CheckFinding $finding): array => [$finding->type->value, $finding->wayOut], $found))->toBe($waysOut);
})->with([
    'no box anywhere' => [[], [['users-refused', 'take the panel out of exclude_panels and tick its box on their roles, or set its access to false under panels in config/fin-protector.php or in the plugin\'s accessPermission(), before the user model asks for it']]],
    'a custom entry of the same key has the box' => [
        ['fin-protector.panels' => ['staff' => ['access' => 'Open Staff']], 'fin-protector.custom' => ['Open Staff' => ['label' => 'Open the staff panel']]],
        [['users-refused', 'tick its box on their roles, on the Roles screen, before the user model asks for it']],
    ],
]);

it('reads the users in chunks, however many there are', function (): void {
    $this->usesModel(OwnRule::class);
    finProtectorPanelsHeld();

    $rows = [];

    for ($number = 1; $number <= 2 * PanelReading::CHUNK + 1; $number++) {
        $rows[] = ['name' => 'User '.$number, 'email' => $number.'@example.test'];
    }

    foreach (array_chunk($rows, 250) as $some) {
        DB::table('users')->insert($some);
    }

    finProtectorRowsInPlace();
    $this->nextRequest();

    $chunks = $begun = 0;
    DB::listen(function ($query) use (&$chunks): void {
        $chunks += (int) (str_contains($query->sql, 'limit '.PanelReading::CHUNK) && str_contains($query->sql, 'users'));
    });
    $plans = app(RowPlanner::class)->plan(null);
    Event::listen(TransactionBeginning::class, function () use (&$begun): void {
        $begun++;
    });

    $people = app(PanelReading::class)->people($plans);

    // A transaction for each chunk, and none that spans the pass.
    expect($chunks)->toBe(3)
        ->and($begun)->toBe(3)
        ->and($people[0]->count)->toBe(2 * PanelReading::CHUNK + 1);
})->skip(fn (): bool => getenv('FIN_PROTECTOR_LARGE_TABLE') !== '1', 'A table of more than a thousand users: set FIN_PROTECTOR_LARGE_TABLE=1 to run it.');

it('hands a model back to no one: the users it read are not kept', function (): void {
    $this->usesModel(OwnRule::class);
    finProtectorPanelsHeld();
    $user = $this->member();

    $people = app(PanelReading::class);
    finProtectorRowsInPlace();
    $found = $people->people(app(RowPlanner::class)->plan(null));

    expect($found)->not->toBe([])
        ->and(array_filter($found, static fn (CheckFinding $finding): bool => array_filter(get_object_vars($finding), static fn (mixed $value): bool => $value instanceof Model) !== []))->toBe([])
        ->and($user->fresh()?->getAttribute('remember_token'))->toBeNull();
});

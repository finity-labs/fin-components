<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Roles\PermissionRows;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * What the check says where the config names a super admin role that gives
 * nobody anything: the role is missing, nobody holds it, or spatie's teams
 * switch it off. At most one of the three, and nothing where it works. A run
 * of the generator makes no role, so its last line counts the same warning, in
 * a dry run and in a real one.
 */
afterEach(function (): void {
    app(PermissionRegistrar::class)->teams = false;
});

/**
 * The text and the way out of each type, written out: both are printed and
 * stand in the JSON.
 */
const FIN_PROTECTOR_FINDINGS_SAID = [
    'no-super-admin-role' => ['the super admin role named in config/fin-protector.php does not exist', 'php artisan fin-protector:super-admin'],
    'no-super-admin' => ['nobody holds the super admin role', 'php artisan fin-protector:super-admin'],
    'super-admin-with-teams' => ['spatie\'s teams are on, so the super admin role in config/fin-protector.php gives nobody anything', 'set super_admin.role to null, and use spatie\'s own Gate::before recipe'],
];

/**
 * A host with one model whose policy is whole and whose keys have their
 * rows, so a check finds no error and no warning of its own. A user holds
 * another role there, which is no super admin.
 */
function finProtectorFindingsHost(): HostTree
{
    $tree = HostTree::make();
    $keys = finProtectorKeysOf($tree, $tree->resource($tree->model('Models\\Invoice'), only: ['viewAny', 'view']));

    $tree->policy('Policies\\InvoicePolicy', finProtectorPolicyCode($tree->root.'Policies\\InvoicePolicy', finProtectorMethods($keys), [User::class]));

    finProtectorRowsInPlace();
    finProtectorFindingsRole('editor', held: true);
    finProtectorNewProcess($tree);

    return $tree;
}

/**
 * A role, held by a user of its own where the test asks for one. The user
 * has the role's name.
 */
function finProtectorFindingsRole(string $name = 'super_admin', string $guard = 'web', bool $held = false): void
{
    $role = Role::query()->create(['name' => $name, 'guard_name' => $guard]);

    if ($held) {
        User::query()->create(['name' => $name, 'email' => "{$name}@example.test"])->roles()->attach($role);
    }
}

/**
 * @param  list<string>  $tables  in an order their foreign keys allow
 */
function finProtectorFindingsLoses(array $tables): void
{
    foreach ($tables as $table) {
        Schema::drop($table);
    }
}

/**
 * One check, read from its JSON, with what it says of the super admin role
 * apart from the rest, and the statements it sent.
 *
 * @param  array<string, mixed>  $parameters
 *
 * @return array{exit: int, errors: int, warnings: int, notes: int, accepted: int, skipped: list<string>, role: list<array<string, mixed>>, statements: list<string>}
 */
function finProtectorFindingsCheck(HostTree $tree, array $parameters = []): array
{
    finProtectorNewProcess($tree);

    $statements = [];
    $listening = true;

    DB::listen(static function ($query) use (&$statements, &$listening): void {
        if ($listening) {
            $statements[] = $query->sql;
        }
    });

    [$exit, , $printed] = finProtectorCheck(['--json' => true, ...$parameters]);
    $listening = false;
    $object = json_decode($printed, true, flags: JSON_THROW_ON_ERROR);

    return [
        'exit' => $exit,
        'errors' => $object['errors'],
        'warnings' => $object['warnings'],
        'notes' => $object['notes'],
        'accepted' => $object['accepted'],
        'skipped' => array_column($object['skipped'], 'part'),
        'role' => array_values(array_filter($object['findings'], static fn (array $finding): bool => str_contains($finding['type'], 'super-admin'))),
        'statements' => $statements,
    ];
}

/**
 * One run of the generator's command in a new process: its exit code, and
 * its lines about what is open, in either form.
 *
 * @param  array<string, mixed>  $parameters
 *
 * @return array{0: int, 1: list<string>}
 */
function finProtectorFindingsRun(HostTree $tree, array $parameters = []): array
{
    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate($parameters);

    return [$exit, array_values(array_filter($lines, static fn (string $line): bool => str_starts_with($line, 'Still open') || str_starts_with($line, 'A run would leave open')))];
}

/**
 * A second model with no policy and no rows, so that a run has something to
 * write, and settles every finding it makes. The fresh process a run starts
 * is faked.
 */
function finProtectorFindingsWork(HostTree $tree): void
{
    $tree->resource($tree->model('Models\\Post'), only: ['viewAny', 'view']);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());
}

/**
 * A finding as the JSON has it.
 *
 * @return array<string, mixed>
 */
function finProtectorFindingsSays(string $type, bool $accepted = false): array
{
    [$text, $wayOut] = FIN_PROTECTOR_FINDINGS_SAID[$type];

    return ['level' => 'warning', 'type' => $type, 'subject' => 'super_admin', 'guard' => null, 'file' => null, 'text' => $text, 'way_out' => $wayOut, 'accepted' => $accepted, 'count' => null];
}

it('warns where the named super admin role gives nobody anything, and a run of the generator counts the same', function (string $state, ?string $type, int $warnings, int $strict, int $statements, array $accept = []): void {
    $tree = finProtectorFindingsHost();

    match ($state) {
        'missing' => null,
        'not named', 'nobody' => finProtectorFindingsRole(),
        'held' => finProtectorFindingsRole(held: true),
        // Not through the model: spatie takes the role from a user the app deletes.
        'gone' => [finProtectorFindingsRole(held: true), DB::table('users')->delete()],
        'teams' => app(PermissionRegistrar::class)->teams = true,
        'no tables' => finProtectorFindingsLoses(['role_has_permissions', 'model_has_permissions', 'model_has_roles', 'roles', 'permissions']),
        'spelling' => finProtectorFindingsRole('Super_Admin', held: true),
        'guard' => finProtectorFindingsRole(guard: 'api', held: true),
    };

    // With no role named, on the same rows: what a check sent and said before there was a setting.
    $before = finProtectorFindingsCheck($tree);

    expect($before['role'])->toBe([])
        ->and([$before['exit'], $before['errors'], $before['warnings'], $before['accepted']])->toBe([0, 0, 0, 0])
        ->and($before['statements'])->not->toBe([])
        ->and(array_filter($before['statements'], static fn (string $sql): bool => str_contains($sql, 'model_has_roles')))->toBe([]);

    config()->set('fin-protector.super_admin.role', $state === 'not named' ? null : 'super_admin');
    config()->set('fin-protector.check.accept', $accept);

    $check = finProtectorFindingsCheck($tree);
    $isAccepted = $type !== null && $warnings === 0;

    expect($check['role'])->toBe($type === null ? [] : [finProtectorFindingsSays($type, $isAccepted)])
        ->and([$check['exit'], $check['errors'], $check['warnings'], $check['accepted']])->toBe([0, 0, $warnings, $isAccepted ? 1 : 0])
        ->and($check['skipped'])->toBe($before['skipped'])->toBe($state === 'no tables' ? ['rows'] : [])
        ->and(count($check['statements']) - count($before['statements']))->toBe($statements)
        ->and(finProtectorFindingsCheck($tree, ['--strict' => true])['exit'])->toBe($strict);

    finProtectorFindingsWork($tree);

    $roles = static fn (): array => $state === 'no tables' ? [] : DB::table('roles')->pluck('name')->all();
    $rolesBefore = $roles();

    // Without the tables a real run writes its files and ends with 1 for the rows, as with no role named.
    expect(finProtectorFindingsRun($tree, ['--dry-run' => true]))->toBe([0, $warnings === 0 ? [] : ['A run would leave open: 0 errors, 1 warning.']])
        ->and(finProtectorFindingsRun($tree))->toBe([$state === 'no tables' ? 1 : 0, $warnings === 0 ? [] : ['Still open: 0 errors, 1 warning. Run php artisan fin-protector:check.']])
        ->and($roles())->toBe($rolesBefore);

    $after = finProtectorFindingsCheck($tree);

    // And a check after the run finds what the run said.
    expect([$after['errors'], $after['warnings'], $after['role']])->toBe([0, $warnings, $check['role']]);
})->with([
    // The state, the type, the open warnings, the exit code of a strict run, the statements more than with no role named.
    'no role named' => ['not named', null, 0, 0, 0],
    'a role that is missing' => ['missing', 'no-super-admin-role', 1, 1, 1],
    'a role nobody holds' => ['nobody', 'no-super-admin', 1, 1, 2],
    'a role a user holds' => ['held', null, 0, 0, 2],
    'a role held by a user who is gone' => ['gone', null, 0, 0, 2],
    'teams on' => ['teams', 'super-admin-with-teams', 1, 1, 0],
    'a missing role, accepted' => ['missing', 'no-super-admin-role', 0, 0, 1, ['no-super-admin-role' => ['super_admin']]],
    'a role nobody holds, accepted' => ['nobody', 'no-super-admin', 0, 0, 2, ['no-super-admin' => ['super_admin']]],
    'teams on, accepted' => ['teams', 'super-admin-with-teams', 0, 0, 0, ['super-admin-with-teams' => ['super_admin']]],
    // The two entries are not called stale: only the rows could show what they accept.
    'no permission tables' => ['no tables', null, 0, 1, 0, ['no-super-admin-role' => ['super_admin'], 'no-super-admin' => ['super_admin']]],
    // MySQL finds this role by the name in the config. It makes nobody a super admin.
    'a role in another spelling, held' => ['spelling', 'no-super-admin-role', 1, 1, 1],
    // The rule does not look at the guard either.
    'a role on a guard no panel uses, held' => ['guard', null, 0, 0, 2],
]);

it('takes a role the app\'s own role model hides for missing, because it makes nobody a super admin', function (): void {
    $tree = finProtectorFindingsHost();
    finProtectorFindingsRole(held: true);
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $hiding = new class extends Role
    {
        protected $table = 'roles';

        protected static function booted(): void
        {
            self::addGlobalScope('retired', static fn (Builder $query) => $query->where('name', '!=', 'super_admin'));
        }
    };

    expect(SuperAdmin::holds(User::query()->where('name', 'super_admin')->sole()))->toBeTrue();

    app(PermissionRegistrar::class)->setRoleClass($hiding::class);

    expect(SuperAdmin::holds(User::query()->where('name', 'super_admin')->sole()))->toBeFalse()
        ->and(finProtectorFindingsCheck($tree)['role'])->toBe([finProtectorFindingsSays('no-super-admin-role')]);
});

it('ends neither the check nor a run of the generator where the tables of the roles are gone', function (array $tables, bool $teams, ?string $type): void {
    $tree = finProtectorFindingsHost();
    finProtectorFindingsRole();
    finProtectorFindingsLoses($tables);
    app(PermissionRegistrar::class)->teams = $teams;

    expect(app(PermissionRows::class)->state())->toBe([RowsState::Ready, null]);

    config()->set('fin-protector.super_admin.role', 'super_admin');

    $check = finProtectorFindingsCheck($tree);

    // The rows are skipped, and none of them is judged. That teams are on takes no table to know.
    expect($check['exit'])->toBe(0)
        ->and($check['skipped'])->toBe(['rows'])
        ->and($check['role'])->toBe($type === null ? [] : [finProtectorFindingsSays($type)])
        // The one kind of note is on the test base's two panels, which ask for no access permission.
        ->and([$check['errors'], $check['warnings'], $check['notes']])->toBe([0, $type === null ? 0 : 1, 1]);

    finProtectorFindingsWork($tree);

    expect(finProtectorFindingsRun($tree, ['--dry-run' => true]))->toBe([0, $type === null ? [] : ['A run would leave open: 0 errors, 1 warning.']])
        ->and(finProtectorFindingsRun($tree))->toBe([0, $type === null ? [] : ['Still open: 0 errors, 1 warning. Run php artisan fin-protector:check.']]);
})->with([
    'all three' => [['role_has_permissions', 'model_has_roles', 'roles'], false, null],
    'all three, with teams on' => [['role_has_permissions', 'model_has_roles', 'roles'], true, 'super-admin-with-teams'],
    'only who holds a role' => [['model_has_roles'], false, null],
]);

it('says nothing of the role in a run for named models and in a run for the rows alone', function (array $parameters): void {
    $tree = finProtectorFindingsHost();
    finProtectorFindingsWork($tree);
    config()->set('fin-protector.super_admin.role', 'super_admin');

    expect(finProtectorFindingsRun($tree, ['--dry-run' => true, ...$parameters]))->toBe([0, []])
        ->and(finProtectorFindingsRun($tree, $parameters))->toBe([0, []])
        // The role is missing, so a run over the whole app has the line.
        ->and(finProtectorFindingsRun($tree, ['--dry-run' => true])[1])->toHaveCount(1);
})->with([
    'a named model' => [['name' => ['Post']]],
    'the rows alone' => [['--rows' => true]],
]);

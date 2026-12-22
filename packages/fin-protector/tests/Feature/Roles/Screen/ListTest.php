<?php

declare(strict_types=1);

use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\ListRoles;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Admin;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\SoftRole;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test']);
    $this->usesPanel('admin', $this->admin);
    $this->web = app(PermissionTree::class)->offered('web');

    $this->editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->editor->givePermissionTo(Permission::findOrCreate($this->web[0], 'web'), Permission::findOrCreate('legacy.thing', 'web'));

    foreach (range(1, 2) as $number) {
        User::create(['name' => 'U'.$number, 'email' => 'u'.$number.'@example.test'])->assignRole($this->editor);
    }
});

/**
 * A role on the second guard, held by three models of that guard's own user
 * class, which is not the class of the default guard.
 */
function finProtectorAgentRole(): Role
{
    Schema::create('admins', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    config()->set('auth.providers.admins', ['driver' => 'eloquent', 'model' => Admin::class]);
    config()->set('auth.guards.backoffice', ['driver' => 'session', 'provider' => 'admins']);

    $agent = Role::create(['name' => 'agent', 'guard_name' => 'backoffice']);

    foreach (range(1, 3) as $number) {
        Admin::create(['name' => 'A'.$number])->assignRole($agent);
    }

    return $agent;
}

it('lists the name as stored, how many permissions and how many holders, on any guard', function (): void {
    $agent = finProtectorAgentRole();
    // A role on a guard the app no longer has, as a renamed guard leaves them. Its users relation has no model to ask.
    $lost = Role::create(['name' => 'lost', 'guard_name' => 'ghost']);
    $page = Livewire::test(ListRoles::class)->assertOk()->assertCanSeeTableRecords([$this->editor, $agent, $lost]);
    $table = $page->instance()->getTable();

    $page->assertTableColumnStateSet('name', 'editor', $this->editor)
        // The editor holds two rows, and the editor offers one of them: legacy.thing is no key it offers.
        ->assertTableColumnStateSet('permissions_count', 1, $this->editor)
        ->assertTableColumnStateSet('permissions_count', 0, $agent)
        ->assertTableColumnStateSet('permissions_count', 0, $lost)
        ->assertTableColumnStateSet('users_count', 2, $this->editor)
        ->assertTableColumnStateSet('users_count', 3, $agent)
        ->assertTableColumnStateSet('users_count', 0, $lost)
        ->assertTableColumnVisible('guard_name')
        ->assertTableColumnStateSet('guard_name', 'backoffice', $agent)
        ->sortTable('users_count', 'desc')
        ->assertCanSeeTableRecords([$agent, $this->editor, $lost], inOrder: true)
        ->sortTable('permissions_count', 'desc')
        ->assertCanSeeTableRecords([$this->editor, $agent], inOrder: true)
        ->sortTable('name')
        ->assertCanSeeTableRecords([$agent, $this->editor, $lost], inOrder: true)
        ->searchTable('edit')
        ->assertCanSeeTableRecords([$this->editor])
        ->assertCanNotSeeTableRecords([$agent]);

    $labels = [];

    foreach ($table->getColumns() as $name => $column) {
        $labels[$name] = (string) $column->getLabel();
    }

    expect($labels)->toBe(['name' => 'Name', 'guard_name' => 'Guard', 'permissions_count' => 'Permissions', 'users_count' => 'Users', 'updated_at' => 'Updated at'])
        ->and($table->getColumn('updated_at')->isToggledHiddenByDefault())->toBeTrue()
        ->and($table->getColumn('name')->isToggleable())->toBeFalse();
});

it('has no bulk action and no row to select, and each row action is an icon button with its own label as tooltip, in the table only', function (): void {
    $table = Livewire::test(ListRoles::class)->instance()->getTable();
    $actions = $table->getFlatRecordActions();

    expect($table->getFlatBulkActions())->toBe([])
        ->and($table->isSelectionEnabled())->toBeFalse()
        ->and(array_keys($actions))->toBe(['view', 'edit', 'replicate', 'delete']);

    $rows = [];

    foreach ($actions as $name => $action) {
        $label = $action->getLabel();
        $rows[$name] = [$action->isIconButton(), filled($label) && $action->getTooltip() === $label];
    }

    expect($rows)->toBe(array_fill_keys(['view', 'edit', 'replicate', 'delete'], [true, true]));

    // Duplicate and Delete are the same actions on the View and Edit pages, which keep their buttons.
    $buttons = [];

    foreach (['view' => ViewRole::class, 'edit' => EditRole::class] as $place => $page) {
        foreach (Livewire::test($page, ['record' => $this->editor->getKey()])->instance()->getCachedHeaderActions() as $action) {
            $buttons[$place.':'.$action->getName()] = $action->isIconButton();
        }
    }

    expect($buttons)->toBe(['view:edit' => false, 'view:replicate' => false, 'edit:view' => false, 'edit:replicate' => false, 'edit:delete' => false]);
});

it("shows a role's share of what the editor offers on its guard as figures with a bar, and reads the held sentence aloud", function (): void {
    $backoffice = app(PermissionTree::class)->offered('backoffice');
    $clerk = Role::create(['name' => 'clerk', 'guard_name' => 'backoffice']);
    $clerk->givePermissionTo(Permission::findOrCreate($backoffice[0], 'backoffice'), Permission::findOrCreate($backoffice[1], 'backoffice'));
    // A row of another guard under a name that guard offers, as an app that changed guards has them: the editor's guard does not offer it.
    DB::table('role_has_permissions')->insert(['permission_id' => Permission::findOrCreate($backoffice[0], 'backoffice')->getKey(), 'role_id' => $this->editor->getKey()]);
    // On a guard no panel uses, the editor offers nothing, whatever the role holds there.
    $lost = Role::create(['name' => 'lost', 'guard_name' => 'ghost']);
    DB::table('role_has_permissions')->insert(['permission_id' => Permission::findOrCreate($this->web[0], 'ghost')->getKey(), 'role_id' => $lost->getKey()]);

    $page = Livewire::test(ListRoles::class)->assertOk();
    $column = $page->instance()->getTable()->getColumn('permissions_count');

    expect($column)->toBeInstanceOf(ViewColumn::class)
        ->and($column->getView())->toBe('fin-protector::tables.columns.share')
        ->and((string) $column->getLabel())->toBe('Permissions')
        ->and($column->isSortable())->toBeTrue();

    $page->assertTableColumnStateSet('permissions_count', 1, $this->editor)
        ->assertTableColumnStateSet('permissions_count', 2, $clerk)
        ->assertTableColumnStateSet('permissions_count', 0, $lost);

    foreach ([[1, count($this->web)], [2, count($backoffice)], [0, 0]] as [$held, $total]) {
        $width = $total > 0 ? (int) round(100 * $held / $total) : 0;

        // The figures read left to right in every language, and a screen reader reads the sentence in their place.
        $page->assertSeeHtml('dir="ltr" aria-hidden="true">'.$held.' / '.$total.'</span>')
            ->assertSeeHtml('<span class="fi-sr-only">'.e(__('fin-protector::editor.count_held', ['selected' => $held, 'total' => $total])).'</span>')
            ->assertSeeHtml('aria-hidden="true"><span style="width: '.$width.'%"');
    }
});

it('reads a role on a guard no panel uses as its View page counts it: the general custom keys of the config are offered there', function (): void {
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users']]);
    FinProtector::forget();

    // What the View page of a role on that guard counts.
    $ghost = app(PermissionTree::class)->offered('ghost');
    $lost = Role::create(['name' => 'lost', 'guard_name' => 'ghost']);
    DB::table('role_has_permissions')->insert(['permission_id' => Permission::findOrCreate('impersonate', 'ghost')->getKey(), 'role_id' => $lost->getKey()]);

    expect($ghost)->toBe(['impersonate']);

    Livewire::test(ListRoles::class)
        ->assertOk()
        ->assertTableColumnStateSet('permissions_count', 1, $lost)
        ->assertSeeHtml('dir="ltr" aria-hidden="true">1 / '.count($ghost).'</span>')
        ->assertSeeHtml('<span class="fi-sr-only">'.e(__('fin-protector::editor.count_held', ['selected' => 1, 'total' => count($ghost)])).'</span>')
        ->assertSeeHtml('aria-hidden="true"><span style="width: 100%"');
});

it('counts the share in one query, so the list costs no query per row', function (): void {
    Role::create(['name' => 'writer', 'guard_name' => 'web'])->givePermissionTo(Permission::findOrCreate($this->web[1], 'web'));

    $queries = function (): int {
        DB::flushQueryLog();
        Livewire::test(ListRoles::class)->assertOk();

        return count(DB::getQueryLog());
    };

    DB::enableQueryLog();
    // Each count is taken on a second render: the first reads what later renders keep.
    $queries();
    $two = $queries();

    foreach (range(2, 5) as $held) {
        Role::create(['name' => 'role '.$held, 'guard_name' => 'web'])->givePermissionTo(array_map(fn (string $key): Permission => Permission::findOrCreate($key, 'web'), array_slice($this->web, 0, $held)));
    }

    $queries();
    $six = $queries();
    DB::disableQueryLog();

    expect(Role::query()->count())->toBe(6)
        ->and($six)->toBe($two);

    $page = Livewire::test(ListRoles::class);

    foreach (range(1, 5) as $held) {
        $page->assertSeeHtml('dir="ltr" aria-hidden="true">'.$held.' / '.count($this->web).'</span>');
    }
});

it('shows how many hold a role as a gray badge with the user icon', function (): void {
    $column = Livewire::test(ListRoles::class)->instance()->getTable()->getColumn('users_count');

    expect($column)->toBeInstanceOf(TextColumn::class)
        ->and($column->isBadge())->toBeTrue()
        ->and($column->getColor(2))->toBe('gray')
        ->and($column->getIcon(2))->toBe(Heroicon::User)
        ->and((string) $column->getLabel())->toBe('Users')
        ->and($column->isSortable())->toBeTrue();
});

it('shows no guard column while every role is on one guard', function (): void {
    Livewire::test(ListRoles::class)->assertTableColumnHidden('guard_name');
});

it('counts the guards once per render, and shows the guard column when a second guard comes and hides it when it goes', function (): void {
    $counted = 0;

    // Matched by its words and not by its quotes: SQLite quotes a column in double quotes, MySQL in backticks.
    DB::listen(function (QueryExecuted $query) use (&$counted): void {
        if (str_contains($query->sql, 'count(distinct') && str_contains($query->sql, 'guard_name')) {
            $counted++;
        }
    });

    $page = Livewire::test(ListRoles::class);
    $first = $counted;
    $page->assertTableColumnHidden('guard_name');

    $agent = Role::create(['name' => 'agent', 'guard_name' => 'backoffice']);
    $counted = 0;
    $page->call('$refresh');
    $second = $counted;
    $page->assertTableColumnVisible('guard_name');

    $agent->delete();
    $counted = 0;
    $page->call('$refresh');
    $third = $counted;
    $page->assertTableColumnHidden('guard_name');

    expect([$first, $second, $third])->toBe([1, 1, 1]);
});

it('has no guard column in the response of the delete that took the last role of a second guard', function (): void {
    $agent = Role::create(['name' => 'agent', 'guard_name' => 'backoffice']);
    $counted = 0;

    DB::listen(function (QueryExecuted $query) use (&$counted): void {
        if (str_contains($query->sql, 'count(distinct') && str_contains($query->sql, 'guard_name')) {
            $counted++;
        }
    });

    $page = Livewire::test(ListRoles::class)->assertTableColumnVisible('guard_name');
    $counted = 0;

    $page->callTableAction('delete', $agent);

    // Two requests: the one that opens the dialog counts once, and the one that deletes counts for the table the action is called on and once more for the table it draws after the delete.
    expect(Role::query()->pluck('guard_name')->unique()->all())->toBe(['web'])
        ->and($counted)->toBe(3);

    $page->assertTableColumnHidden('guard_name');
});

it('says in the delete confirmation how many hold the role, on the row and on the edit page', function (): void {
    $agent = finProtectorAgentRole();
    $empty = Role::create(['name' => 'empty', 'guard_name' => 'web']);
    $single = Role::create(['name' => 'single', 'guard_name' => 'web']);
    $this->admin->assignRole($single);
    // On a guard the app does not have, the role's own users relation has no model to count.
    $lost = Role::create(['name' => 'lost', 'guard_name' => 'ghost']);

    $description = fn ($page): string => (string) $page->instance()->getMountedAction()->getModalDescription();

    expect($description(Livewire::test(ListRoles::class)->mountTableAction('delete', $agent)))->toBe('3 users hold this role and lose it when it is deleted.')
        ->and($description(Livewire::test(ListRoles::class)->mountTableAction('delete', $single)))->toBe('1 user holds this role and loses it when it is deleted.')
        ->and($description(Livewire::test(ListRoles::class)->mountTableAction('delete', $empty)))->toBe('Nobody holds this role.')
        ->and($description(Livewire::test(ListRoles::class)->mountTableAction('delete', $lost)))->toBe('Nobody holds this role.')
        ->and($description(Livewire::test(EditRole::class, ['record' => $this->editor->getKey()])->mountAction('delete')))->toBe('2 users hold this role and lose it when it is deleted.');
});

it('deletes a role with what links it to its holders and its permissions, and leaves the permission rows', function (): void {
    $agent = finProtectorAgentRole();
    $empty = Role::create(['name' => 'empty', 'guard_name' => 'web']);

    Livewire::test(ListRoles::class)->callTableAction('delete', $agent);
    Livewire::test(EditRole::class, ['record' => $this->editor->getKey()])->callAction('delete')->assertRedirect(RoleResource::getUrl('index'));

    expect(Role::query()->pluck('name')->all())->toBe(['empty'])
        ->and(DB::table('model_has_roles')->count())->toBe(0)
        ->and(DB::table('role_has_permissions')->count())->toBe(0)
        ->and(Permission::query()->count())->toBe(2);
});

/**
 * A role on a guard the app no longer has, as a renamed guard leaves them:
 * it holds a row of its own guard and a row of a guard that is still there,
 * and one user holds it. spatie's own delete hook asks such a role's guard
 * for its user model, finds none and throws.
 */
function finProtectorLostRole(string $name, string $class = Role::class): Role
{
    $lost = $class::create(['name' => $name, 'guard_name' => 'ghost']);

    foreach ([Permission::findOrCreate('ghost.thing', 'ghost'), Permission::findOrCreate('legacy.thing', 'web')] as $row) {
        DB::table('role_has_permissions')->insert(['permission_id' => $row->getKey(), 'role_id' => $lost->getKey()]);
    }

    DB::table('model_has_roles')->insert(['role_id' => $lost->getKey(), 'model_type' => User::class, 'model_id' => User::query()->value('id')]);

    return $lost;
}

it('deletes a role of a guard the app no longer has with every row that points at it, from the list and from the edit page', function (): void {
    $registrar = app(PermissionRegistrar::class);
    $lost = finProtectorLostRole('lost');
    $gone = finProtectorLostRole('gone');

    // As on tables without the foreign keys of spatie's migration, where no row goes by itself when its role does.
    Schema::disableForeignKeyConstraints();

    try {
        $registrar->getPermissions();
        $forgotten = 0;
        Event::listen(function (KeyForgotten $event) use (&$forgotten, $registrar): void {
            $forgotten += (int) ($event->key === $registrar->cacheKey);
        });

        Livewire::test(ListRoles::class)->callTableAction('delete', $lost);

        // spatie's cache is forgotten, though no model event said that the role is gone.
        expect($forgotten)->toBe(1);

        Livewire::test(EditRole::class, ['record' => $gone->getKey()])->callAction('delete')->assertRedirect(RoleResource::getUrl('index'));
    } finally {
        Schema::enableForeignKeyConstraints();
    }

    // What is left is the editor's: its two holders, its two permissions, and every permission row.
    expect(Role::query()->pluck('name')->all())->toBe(['editor'])
        ->and(DB::table('model_has_roles')->pluck('role_id')->unique()->all())->toBe([$this->editor->getKey()])
        ->and(DB::table('role_has_permissions')->pluck('role_id')->unique()->all())->toBe([$this->editor->getKey()])
        ->and(Permission::query()->count())->toBe(3)
        ->and(DB::transactionLevel())->toBe(0);
});

it('deletes a role whose guard names a user class that is gone, like a role of a guard the app no longer has', function (): void {
    // The guard is still in the config, and its provider names a model nothing can load.
    config()->set('auth.providers.ghosts', ['driver' => 'eloquent', 'model' => 'App\\Models\\Ghost']);
    config()->set('auth.guards.ghost', ['driver' => 'session', 'provider' => 'ghosts']);

    $lost = finProtectorLostRole('lost');

    expect(getModelForGuard('ghost'))->toBe('App\\Models\\Ghost');

    Schema::disableForeignKeyConstraints();

    try {
        Livewire::test(ListRoles::class)->callTableAction('delete', $lost);
    } finally {
        Schema::enableForeignKeyConstraints();
    }

    expect(Role::query()->pluck('name')->all())->toBe(['editor'])
        ->and(DB::table('model_has_roles')->pluck('role_id')->unique()->all())->toBe([$this->editor->getKey()])
        ->and(DB::table('role_has_permissions')->pluck('role_id')->unique()->all())->toBe([$this->editor->getKey()])
        ->and(DB::transactionLevel())->toBe(0);
});

it('leaves a role as it was when something refuses its deletion', function (): void {
    // A host's own listener. It runs after spatie's hook, which has taken the permissions and the holders off by then.
    Role::deleting(fn (Role $role): bool => $role->name !== 'editor');

    Livewire::test(ListRoles::class)->callTableAction('delete', $this->editor);

    expect(Role::query()->pluck('name')->all())->toBe(['editor'])
        ->and($this->editor->permissions()->count())->toBe(2)
        ->and(DB::table('model_has_roles')->where('role_id', $this->editor->getKey())->count())->toBe(2)
        ->and(DB::transactionLevel())->toBe(0);
});

it('deletes a role the way its model says where the model soft-deletes, on a guard the app no longer has too', function (): void {
    // A server keeps the column between runs, so it is made only where it is missing and taken off again.
    if (! Schema::hasColumn('roles', 'deleted_at')) {
        Schema::table('roles', fn (Blueprint $table) => $table->softDeletes());
    }

    try {
        app(PermissionRegistrar::class)->setRoleClass(SoftRole::class);
        $lost = finProtectorLostRole('lost', SoftRole::class);

        Livewire::test(ListRoles::class)->callTableAction('delete', $lost);

        // Soft-deleted, and whole: spatie leaves such a role what it holds, so that it can come back.
        expect(SoftRole::withTrashed()->find($lost->getKey())?->trashed())->toBeTrue()
            ->and(DB::table('role_has_permissions')->where('role_id', $lost->getKey())->count())->toBe(2)
            ->and(DB::table('model_has_roles')->where('role_id', $lost->getKey())->count())->toBe(1);
    } finally {
        Schema::table('roles', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
});

it('duplicates a role with everything it holds, under a name of its own, and opens the copy', function (): void {
    // A row of another guard under a name the editor offers, as an app that changed guards has them.
    $foreign = Permission::create(['name' => $this->web[1], 'guard_name' => 'backoffice']);
    DB::table('role_has_permissions')->insert(['permission_id' => $foreign->getKey(), 'role_id' => $this->editor->getKey()]);

    $page = Livewire::test(ListRoles::class)->mountTableAction('replicate', $this->editor);

    // The dialog starts empty: the source's own name can never be the copy's.
    expect($page->instance()->getMountedAction()->getRawData())->toBe(['name' => null]);

    $copied = Livewire::test(ListRoles::class)->callTableAction('replicate', $this->editor, data: ['name' => 'copy'])->assertHasNoTableActionErrors();
    $copy = Role::query()->where('name', 'copy')->sole();

    $copied->assertRedirect(RoleResource::getUrl('edit', ['record' => $copy]));

    $held = fn (Role $role): array => $role->permissions()->orderBy('id')->get()->map(fn (Permission $row): string => $row->name.'@'.$row->guard_name)->all();

    expect($copy->guard_name)->toBe('web')
        ->and($held($copy))->toBe($held($this->editor))
        ->and($held($copy))->toBe([$this->web[0].'@web', 'legacy.thing@web', $this->web[1].'@backoffice'])
        ->and(DB::table('model_has_roles')->where('role_id', $copy->getKey())->count())->toBe(0)
        ->and(DB::table('model_has_roles')->where('role_id', $this->editor->getKey())->count())->toBe(2);

    Livewire::test(ViewRole::class, ['record' => $this->editor->getKey()])->callAction('replicate', data: ['name' => 'copy two'])->assertHasNoActionErrors();
    Livewire::test(EditRole::class, ['record' => $this->editor->getKey()])->callAction('replicate', data: ['name' => 'copy three'])->assertHasNoActionErrors();

    expect(Role::query()->whereIn('name', ['copy two', 'copy three'])->get()->map(fn (Role $role): int => $role->permissions()->count())->all())->toBe([3, 3]);
});

it('checks the name of a copy like any role name, on the guard of its source', function (): void {
    Role::create(['name' => 'writer', 'guard_name' => 'web']);
    Role::create(['name' => 'agent', 'guard_name' => 'backoffice']);

    $duplicate = fn (string $name) => Livewire::test(ListRoles::class)->callTableAction('replicate', $this->editor, data: ['name' => $name]);

    $duplicate('')->assertHasTableActionErrors(['name' => 'required']);
    $duplicate(str_repeat('a', 256))->assertHasTableActionErrors(['name' => 'max']);
    $duplicate('editor')->assertHasTableActionErrors(['name' => 'unique']);
    $duplicate('writer')->assertHasTableActionErrors(['name' => 'unique']);

    expect(Role::query()->count())->toBe(3);

    $duplicate('agent')->assertHasNoTableActionErrors();

    expect(Role::query()->where('name', 'agent')->orderBy('id')->pluck('guard_name')->all())->toBe(['backoffice', 'web']);
});

it('leaves no half copy behind when the permissions cannot be copied', function (): void {
    DB::listen(function ($query): void {
        if (str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'role_has_permissions')) {
            throw new RuntimeException('the copy failed');
        }
    });

    try {
        Livewire::test(ListRoles::class)->callTableAction('replicate', $this->editor, data: ['name' => 'copy']);
    } catch (RuntimeException $exception) {
        $thrown = $exception->getMessage();
    }

    expect($thrown ?? null)->toBe('the copy failed')
        ->and(Role::query()->where('name', 'copy')->exists())->toBeFalse()
        ->and(DB::transactionLevel())->toBe(0);
});

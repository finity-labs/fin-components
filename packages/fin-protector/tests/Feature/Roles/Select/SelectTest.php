<?php

declare(strict_types=1);

use Filament\Forms\Components\Select;
use FinityLabs\FinProtector\Forms\Components\RolesSelect;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Teams\Team;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages\CreateUser;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages\EditUser;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

// The user of the form signs in on the web guard. One role is on another guard, and the narrowed panel's role resource hides super_admin.
beforeEach(function (): void {
    $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test']);
    $this->person = User::create(['name' => 'Person', 'email' => 'person@example.test']);

    $this->writer = Role::create(['name' => 'writer', 'guard_name' => 'web']);
    $this->clerk = Role::create(['name' => 'clerk', 'guard_name' => 'backoffice']);
    $this->super = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
    $this->editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);
});

/**
 * The edit page of the person on one panel.
 */
function finProtectorEditsPerson(string $panel): Testable
{
    test()->usesPanel($panel, test()->admin);

    return Livewire::test(EditUser::class, ['record' => test()->person->getKey()]);
}

/**
 * The select as the page built it.
 */
function finProtectorSelect(Testable $page): RolesSelect
{
    return $page->instance()->form->getFlatFields(withHidden: true)['roles'];
}

/**
 * The text Filament shows below a field, or null.
 */
function finProtectorHelperText(RolesSelect $select): ?string
{
    $below = $select->getChildSchema($select::BELOW_CONTENT_SCHEMA_KEY)?->getComponents()[0] ?? null;

    return $below === null ? null : (string) $below->getContent();
}

/**
 * The names of the roles the person holds as the pivot table has them, with
 * the guard of each.
 *
 * @return list<string>
 */
function finProtectorHolds(?User $user = null): array
{
    return DB::table('model_has_roles')
        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
        ->where('model_id', ($user ?? test()->person)->getKey())
        ->where('model_type', User::class)
        ->orderBy('roles.name')
        ->get()
        ->map(fn (object $row): string => $row->name.'@'.$row->guard_name)
        ->all();
}

/**
 * Give the person a role past spatie, which would refuse one of another
 * guard.
 */
function finProtectorHand(Role ...$roles): void
{
    foreach ($roles as $role) {
        DB::table('model_has_roles')->insert(['role_id' => $role->getKey(), 'model_type' => User::class, 'model_id' => test()->person->getKey()]);
    }
}

it('is Filament\'s select for many roles, searchable, preloaded, labelled from the translation file and kept out of the data the page saves', function (): void {
    // Read once so the file is loaded, then one of its lines is replaced. Filament would make "Roles" of the field's name by itself.
    __('fin-protector::roles.select.label');
    app('translator')->addLines(['roles.select.label' => 'Rollen'], app()->getLocale(), 'fin-protector');

    $select = finProtectorSelect(finProtectorEditsPerson('people'));

    expect($select)->toBeInstanceOf(Select::class)
        ->and($select->isMultiple())->toBeTrue()
        ->and($select->isSearchable())->toBeTrue()
        ->and($select->isPreloaded())->toBeTrue()
        ->and($select->isDehydrated())->toBeFalse()
        ->and($select->isDisabled())->toBeFalse()
        ->and(finProtectorHelperText($select))->toBeNull()
        ->and((string) $select->getLabel())->toBe('Rollen')
        ->and(__('fin-protector::roles.select.teams'))->toBe('Roles per team are not supported yet, so roles cannot be assigned here.');
});

it('offers the roles of the guard the user signs in on, by name, in the order of their names', function (): void {
    expect(finProtectorSelect(finProtectorEditsPerson('people'))->getOptions())->toBe([
        $this->editor->getKey() => 'editor',
        $this->super->getKey() => 'super_admin',
        $this->writer->getKey() => 'writer',
    ]);
});

it('offers the roles of every guard the user\'s model signs in on, each with its guard', function (): void {
    config()->set('auth.guards.backoffice.provider', 'users');
    Role::create(['name' => 'editor', 'guard_name' => 'backoffice']);

    $page = finProtectorEditsPerson('people');

    expect(array_values(finProtectorSelect($page)->getOptions()))->toBe(['clerk (backoffice)', 'editor (backoffice)', 'editor (web)', 'super_admin (web)', 'writer (web)']);

    $page->fillForm(['roles' => [$this->clerk->getKey(), $this->editor->getKey()]])->call('save')->assertHasNoFormErrors();

    expect(finProtectorHolds())->toBe(['clerk@backoffice', 'editor@web']);

    finProtectorEditsPerson('people')->fillForm(['roles' => [$this->editor->getKey()]])->call('save')->assertHasNoFormErrors();

    expect(finProtectorHolds())->toBe(['editor@web']);
});

it('puts two roles of one name in the order of their guards, whatever order the table hands them over in', function (): void {
    config()->set('auth.guards.backoffice.provider', 'users');
    // Made after the editor of the web guard, so the table's own order is web first.
    Role::create(['name' => 'editor', 'guard_name' => 'backoffice']);

    // SQLite reads "order by name" off the unique index on name and guard, and that index puts the guards in order by
    // itself. Without it the rows come as they were made, and the query is all that orders them. MySQL needs no help.
    if (DB::connection()->getDriverName() === 'sqlite') {
        Schema::table('roles', fn (Blueprint $table) => $table->dropUnique(['name', 'guard_name']));
    }

    expect(array_values(finProtectorSelect(finProtectorEditsPerson('people'))->getOptions()))->toBe(['clerk (backoffice)', 'editor (backoffice)', 'editor (web)', 'super_admin (web)', 'writer (web)']);
});

it('offers on the create page too, where there is no user yet, and gives the new user what was picked', function (): void {
    $this->usesPanel('people', $this->admin);

    $page = Livewire::test(CreateUser::class);

    expect(array_values(finProtectorSelect($page)->getOptions()))->toBe(['editor', 'super_admin', 'writer']);

    $page->fillForm(['name' => 'New', 'email' => 'new@example.test', 'roles' => [$this->writer->getKey()]])->call('create')->assertHasNoFormErrors();

    expect(finProtectorHolds(User::query()->where('email', 'new@example.test')->sole()))->toBe(['writer@web']);
});

it('goes by the guard the edited user names, where a model keeps it per user', function (): void {
    $this->person->setAttribute('guard_name', 'backoffice');

    expect(RolesSelect::make('roles')->model($this->person)->getRoleOptions())->toBe([$this->clerk->getKey() => 'clerk']);
});

it('offers only what the role resource in force on the panel lists', function (): void {
    expect(array_values(finProtectorSelect(finProtectorEditsPerson('narrowed'))->getOptions()))->toBe(['editor', 'writer']);
});

it('shows the roles the user holds among those it offers, and no other', function (): void {
    finProtectorHand($this->editor, $this->super, $this->clerk);

    expect(finProtectorSelect(finProtectorEditsPerson('people'))->getState())->toEqual([$this->editor->getKey(), $this->super->getKey()])
        ->and(finProtectorSelect(finProtectorEditsPerson('narrowed'))->getState())->toEqual([$this->editor->getKey()]);
});

it('gives and takes the roles it offered and leaves every other role the user holds', function (): void {
    finProtectorHand($this->editor, $this->super, $this->clerk);

    finProtectorEditsPerson('narrowed')->fillForm(['roles' => [$this->writer->getKey()]])->call('save')->assertHasNoFormErrors();

    // editor was offered and is taken, writer is given. super_admin is hidden by the host and clerk is on another guard: both stay.
    expect(finProtectorHolds())->toBe(['clerk@backoffice', 'super_admin@web', 'writer@web']);
});

it('saves the user\'s own fields along with the roles and asks spatie for nothing when the picks are left alone', function (): void {
    finProtectorHand($this->editor);

    $page = finProtectorEditsPerson('people')->fillForm(['name' => 'Renamed']);

    DB::enableQueryLog();
    $page->call('save')->assertHasNoFormErrors();

    $pivot = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => str_contains($sql, 'model_has_roles')));

    // What the user holds is read once by the save and once when Filament fills the form again after it. Nothing is given or taken.
    expect($this->person->refresh()->name)->toBe('Renamed')
        ->and(finProtectorHolds())->toBe(['editor@web'])
        ->and($pivot)->toHaveCount(2)
        ->and($pivot[0])->toStartWith('select')
        ->and($pivot[1])->toStartWith('select');
});

it('reads a role it offers and the user holds as held, under a scope on the role model that the screen\'s own query takes off, and gives it no second time', function (): void {
    finProtectorHand($this->writer);

    // What Filament puts on a model when another resource on it is scoped to the tenant: a scope under the panel's tenancy name, which Filament takes off for a resource that is not scoped, as the roles screen is not. Here it finds nothing.
    $panel = filament()->getPanel('people')->tenant(Team::class);
    Role::addGlobalScope($panel->getTenancyScopeName(), fn (Builder $query) => $query->whereRaw('1 = 0'));

    try {
        $page = finProtectorEditsPerson('people');
        $select = finProtectorSelect($page);

        expect(Role::query()->count())->toBe(0)
            ->and(array_keys($select->getRoleOptions()))->toContain($this->writer->getKey())
            ->and($select->getState())->toEqual([$this->writer->getKey()])
            ->and($select->getHeldRoleKeys($this->person))->toBe([(string) $this->writer->getKey()]);

        $page->call('save')->assertHasNoFormErrors();
    } finally {
        // A scope is kept per model class for the whole process.
        Role::clearBootedModels();
    }

    expect(finProtectorHolds())->toBe(['writer@web']);
});

it('does not give a role it did not offer, whatever the request carries', function (): void {
    $page = finProtectorEditsPerson('narrowed');

    // Filament's select refuses a value that is none of its options.
    $page->set('data.roles', [(string) $this->super->getKey(), (string) $this->clerk->getKey()])->call('save')->assertHasFormErrors(['roles.0', 'roles.1']);

    expect(finProtectorHolds())->toBe([]);

    // And past that check, the save itself goes by what it offers.
    $select = finProtectorSelect($page);
    $select->state([(string) $this->super->getKey(), (string) $this->clerk->getKey(), (string) $this->writer->getKey(), 'no such role', ['nested']]);
    $select->saveRelationships();

    expect(finProtectorHolds())->toBe(['writer@web']);

    // No state at all is nothing picked.
    $select->state(null);
    $select->saveRelationships();

    expect(finProtectorHolds())->toBe([]);
});

it('offers nothing to a model that cannot hold roles, and reads none of it', function (): void {
    config()->set('auth.providers.things', ['driver' => 'eloquent', 'model' => Thing::class]);
    config()->set('auth.guards.things', ['driver' => 'session', 'provider' => 'things']);
    Role::create(['name' => 'keeper', 'guard_name' => 'things']);

    $select = RolesSelect::make('roles')->model(Thing::create(['name' => 'a thing']));

    expect($select->getOfferedRoles()->all())->toBe([])
        ->and($select->getRoleOptions())->toBe([])
        ->and($select->getHeldRoleKeys(new Thing))->toBe([]);
});

it('gives the role that was picked where another role is named like its key', function (): void {
    $twin = Role::create(['name' => (string) $this->editor->getKey(), 'guard_name' => 'web']);

    finProtectorEditsPerson('people')->fillForm(['roles' => [$this->editor->getKey()]])->call('save')->assertHasNoFormErrors();

    expect(finProtectorHolds())->toBe(['editor@web']);

    finProtectorEditsPerson('people')->fillForm(['roles' => [$twin->getKey()]])->call('save')->assertHasNoFormErrors();

    expect(finProtectorHolds())->toBe([$this->editor->getKey().'@web']);
});

it('writes the roles of one save together or not at all', function (): void {
    finProtectorHand($this->editor);

    // The second role the save gives cannot be written.
    DB::listen(function ($query): void {
        if (str_starts_with($query->sql, 'insert into') && str_contains($query->sql, 'model_has_roles') && in_array($this->writer->getKey(), $query->bindings, true)) {
            throw new RuntimeException('the table refused the row');
        }
    });

    $page = finProtectorEditsPerson('people');
    $select = finProtectorSelect($page);
    $select->state([(string) $this->super->getKey(), (string) $this->writer->getKey()]);

    expect(fn () => $select->saveRelationships())->toThrow(RuntimeException::class, 'the table refused the row')
        ->and(finProtectorHolds())->toBe(['editor@web']);
});

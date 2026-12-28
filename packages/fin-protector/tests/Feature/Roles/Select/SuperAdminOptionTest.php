<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Forms\Components\RolesSelect;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages\CreateUser;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages\EditUser;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

const FIN_PROTECTOR_HELD_LINE = 'This user is a super admin. Only a super admin can change that.';

// One super admin, one admin who is none, and the person whose form they open.
beforeEach(function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $this->super = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
    $this->writer = Role::create(['name' => 'writer', 'guard_name' => 'web']);
    $this->editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $this->boss = User::create(['name' => 'Boss', 'email' => 'boss@example.test']);
    $this->boss->assignRole($this->super);
    $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test']);
    $this->person = User::create(['name' => 'Person', 'email' => 'person@example.test']);
});

/**
 * The edit page of one user, with another one signed in, each as a request
 * finds them: with no relation loaded.
 */
function finProtectorOpensUser(User $signedIn, User $edited): Testable
{
    test()->usesPanel('people', $signedIn->fresh());

    return Livewire::test(EditUser::class, ['record' => $edited->getKey()]);
}

/**
 * What the role select on a page offers.
 *
 * @return list<string>
 */
function finProtectorOffers(Testable $page): array
{
    $select = $page->instance()->form->getFlatFields(withHidden: true)['roles'];

    return $select instanceof RolesSelect ? array_values($select->getOptions()) : [];
}

/**
 * The names of the roles a user holds, counted from the rows of the table.
 *
 * @return list<string>
 */
function finProtectorHeldRows(User $user): array
{
    return DB::table('model_has_roles')
        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
        ->where('model_type', User::class)
        ->where('model_id', $user->getKey())
        ->orderBy('roles.name')
        ->pluck('roles.name')
        ->all();
}

it('offers the super admin role to a super admin alone, and leaves it where it is on everybody else\'s save', function (string $who, bool $holds, bool $offered, bool $line, array $saved, ?array $posted): void {
    if ($holds) {
        $this->person->assignRole($this->super);
    }

    $page = finProtectorOpensUser($this->{$who}, $this->person);

    expect(finProtectorOffers($page))->toBe($offered ? ['editor', 'super_admin', 'writer'] : ['editor', 'writer'])
        ->and(str_contains($page->html(), FIN_PROTECTOR_HELD_LINE))->toBe($line);

    $page->fillForm(['roles' => [$this->writer->getKey()]])->call('save')->assertHasNoFormErrors();

    expect(finProtectorHeldRows($this->person))->toBe($saved);

    // The role in the request itself, past what the page shows, with a name and a role beside it that would be saved too.
    $page = finProtectorOpensUser($this->{$who}, $this->person)
        ->set('data.name', 'Renamed')
        ->set('data.roles', [(string) $this->super->getKey(), (string) $this->editor->getKey()])
        ->call('save');

    if ($posted === null) {
        $page->assertHasFormErrors(['roles.0']);
    } else {
        $page->assertHasNoFormErrors();
    }

    expect(finProtectorHeldRows($this->person))->toBe($posted ?? $saved)
        ->and($this->person->fresh()->name)->toBe($posted === null ? 'Person' : 'Renamed');
})->with([
    'a super admin opens one' => ['boss', true, true, false, ['writer'], ['editor', 'super_admin']],
    'a super admin opens somebody who is none' => ['boss', false, true, false, ['writer'], ['editor', 'super_admin']],
    'another admin opens a super admin' => ['admin', true, false, true, ['super_admin', 'writer'], null],
    'another admin opens somebody who is none' => ['admin', false, false, false, ['writer'], null],
]);

it('keeps the role on its holder where another admin empties the field', function (): void {
    $this->person->assignRole($this->super, $this->writer);

    finProtectorOpensUser($this->admin, $this->person)->fillForm(['roles' => []])->call('save')->assertHasNoFormErrors();

    expect(finProtectorHeldRows($this->person))->toBe(['super_admin']);
});

it('offers another admin neither the role nor the line on the create page, and makes no user with the role in the request', function (): void {
    $this->usesPanel('people', $this->admin->fresh());

    $page = Livewire::test(CreateUser::class);

    expect(finProtectorOffers($page))->toBe(['editor', 'writer'])
        ->and($page->html())->not->toContain(FIN_PROTECTOR_HELD_LINE);

    $page->fillForm(['name' => 'New', 'email' => 'new@example.test'])
        ->set('data.roles', [(string) $this->super->getKey()])
        ->call('create')
        ->assertHasFormErrors(['roles.0']);

    expect(User::query()->where('email', 'new@example.test')->exists())->toBeFalse()
        ->and(DB::table('model_has_roles')->count())->toBe(1);
});

it('is the field it was while no role is named', function (): void {
    config()->set('fin-protector.super_admin.role', null);
    $this->person->assignRole($this->super);

    $page = finProtectorOpensUser($this->admin, $this->person);

    expect(finProtectorOffers($page))->toBe(['editor', 'super_admin', 'writer'])
        ->and($page->html())->not->toContain(FIN_PROTECTOR_HELD_LINE);

    $page->fillForm(['roles' => [$this->writer->getKey()]])->call('save')->assertHasNoFormErrors();

    expect(finProtectorHeldRows($this->person))->toBe(['writer']);
});

it('offers a role of nearly the same name to everybody', function (): void {
    // Renamed and not made beside it: a database that compares names without case takes the two for one.
    $this->super->update(['name' => 'Super_Admin']);
    $this->person->assignRole($this->super);

    $page = finProtectorOpensUser($this->admin, $this->person);

    expect(finProtectorOffers($page))->toContain('Super_Admin')
        ->and($page->html())->not->toContain(FIN_PROTECTOR_HELD_LINE);
});

it('lets a super admin take the role off themselves', function (): void {
    finProtectorOpensUser($this->boss, $this->boss)->fillForm(['roles' => []])->call('save')->assertHasNoFormErrors();

    expect(finProtectorHeldRows($this->boss))->toBe([]);
});

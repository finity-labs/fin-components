<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Resources\Roles\Pages\CreateRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\EditRole;
use FinityLabs\FinProtector\Resources\Roles\Pages\ListRoles;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Teams\Team;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('lists, creates and saves roles on a panel with Filament tenancy, where a role belongs to the app and to no tenant', function (): void {
    Schema::create('teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    Gate::policy(Role::class, OpenRolePolicy::class);
    $team = Team::create(['name' => 'Acme']);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $this->usesPanel('tenanted', User::create(['name' => 'Admin', 'email' => 'admin@example.test']));
    Filament::setTenant($team, isQuiet: true);

    expect(RoleResource::isScopedToTenant())->toBeFalse()
        ->and(RoleResource::getUrl('index'))->toEndWith('/tenanted/'.$team->getKey().'/roles');

    Livewire::test(ListRoles::class)->assertOk()->assertCanSeeTableRecords([$role]);
    Livewire::test(CreateRole::class)->fillForm(['name' => 'writer'])->call('create')->assertHasNoFormErrors();
    Livewire::test(EditRole::class, ['record' => $role->getKey()])->fillForm(['name' => 'renamed'])->call('save')->assertHasNoFormErrors();

    expect(Role::query()->orderBy('id')->pluck('name')->all())->toBe(['renamed', 'writer']);
});

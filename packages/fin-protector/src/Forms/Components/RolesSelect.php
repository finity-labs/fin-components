<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Forms\Components;

use Filament\Forms\Components\Select;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Guard;

/**
 * Filament's select, set up to assign roles in a host's own user form:
 * `RolesSelect::make('roles')`. It offers the roles the role resource in
 * force lists, on every guard the user's model signs in on, and a save
 * changes only those: a role the user holds that was not offered stays.
 * The super admin role is offered to a super admin only.
 * Who may see or use the field is the host's to say, with Filament's own
 * visible() and disabled().
 */
class RolesSelect extends Select
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('fin-protector::roles.select.label'));
        // Filament's multiple select is searchable by itself.
        $this->multiple();
        $this->preload();

        // Kept out of the data the page saves the user with: "roles" is no column.
        $this->dehydrated(false);

        // The package does not handle roles per team. Filament saves nothing for a disabled field.
        $this->disabled(static fn (): bool => FinProtectorPlugin::roleResourceClass()::refusesTeams());
        $this->helperText(static function (RolesSelect $component): ?string {
            if (FinProtectorPlugin::roleResourceClass()::refusesTeams()) {
                return __('fin-protector::roles.select.teams');
            }

            return $component->keepsSuperAdmin() ? __('fin-protector::roles.super_admin.held') : null;
        });

        $this->options(static fn (RolesSelect $component): array => $component->getRoleOptions());

        $this->loadStateFromRelationshipsUsing(static function (RolesSelect $component, Model $record): void {
            $held = array_fill_keys($component->getHeldRoleKeys($record), true);

            $component->state(array_values(array_filter(
                array_map(strval(...), array_keys($component->getRoleOptions())),
                static fn (string $key): bool => isset($held[$key]),
            )));
        });

        $this->saveRelationshipsUsing(static function (RolesSelect $component, Model $record, array $state): void {
            // Such a model was offered nothing, so there is nothing to change.
            if (! method_exists($record, 'assignRole') || ! method_exists($record, 'removeRole')) {
                return;
            }

            // Asked again now: what the form offered when it was drawn may have changed since.
            $offered = $component->getOfferedRoles();
            // Filament hands a multiple select's state over as a list of plain values, whatever the request carried.
            $wanted = array_fill_keys(array_map(strval(...), $state), true);
            $held = array_fill_keys($component->getHeldRoleKeys($record), true);

            $change = static function () use ($offered, $wanted, $held, $record): void {
                foreach ($offered as $role) {
                    $key = (string) $role->getKey();

                    // The model, never a name or a key from the form: spatie looks a string up as a name, on the user's first guard only.
                    if (isset($wanted[$key]) && ! isset($held[$key])) {
                        $record->assignRole($role);
                    }

                    if (! isset($wanted[$key]) && isset($held[$key])) {
                        $record->removeRole($role);
                    }
                }
            };

            $offered->first()?->getConnection()->transaction($change);
        });
    }

    /**
     * The roles the select offers: the ones the role resource in force
     * lists, on a guard the user's model signs in on. A model that cannot
     * hold roles is offered none. The super admin role is left out unless a
     * super admin is signed in: the options, the loaded state and the save
     * all read this list, so nobody else gives it or takes it.
     *
     * @return Collection<int, Model>
     */
    public function getOfferedRoles(): Collection
    {
        $user = $this->getRecord() ?? $this->getModel();

        if ($user === null || ! method_exists($user, 'assignRole')) {
            return new Collection;
        }

        return FinProtectorPlugin::roleResourceClass()::getEloquentQuery()
            ->whereIn('guard_name', Guard::getNames($user)->all())
            ->orderBy('name')
            ->orderBy('guard_name')
            ->get()
            // Not in the query: a database that compares names without case would drop a role of nearly the same name too.
            ->reject(static fn (Model $role): bool => SuperAdmin::isRole($role) && ! SuperAdmin::isSignedIn())
            ->values();
    }

    /**
     * Whether the user of the form is a super admin and the one signed in is
     * not. The field then says why the role is not in the list.
     */
    public function keepsSuperAdmin(): bool
    {
        return SuperAdmin::holds($this->getRecord()) && ! SuperAdmin::isSignedIn();
    }

    /**
     * The offered roles as the select's options: the name as stored, with
     * its guard where the offered roles are on more than one.
     *
     * @return array<int|string, string>
     */
    public function getRoleOptions(): array
    {
        $roles = $this->getOfferedRoles();
        $guards = $roles->pluck('guard_name')->unique()->count() > 1;
        $options = [];

        foreach ($roles as $role) {
            $options[$role->getKey()] = $role->getAttribute('name').($guards ? ' ('.$role->getAttribute('guard_name').')' : '');
        }

        return $options;
    }

    /**
     * The keys of the roles a user holds, read from the table as it is now
     * and past every scope of the role model: the offered roles come past
     * the panel's tenancy scope, and a role that is offered and held has to
     * read as held.
     *
     * @return list<string>
     */
    public function getHeldRoleKeys(Model $user): array
    {
        if (! method_exists($user, 'roles')) {
            return [];
        }

        return array_map(strval(...), $user->roles()->withoutGlobalScopes()->get()->modelKeys());
    }
}

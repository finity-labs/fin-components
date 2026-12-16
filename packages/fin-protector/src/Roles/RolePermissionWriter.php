<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Roles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;
use Spatie\Permission\PermissionRegistrar;

/**
 * The one place that writes a role's permissions. It gives and revokes a
 * difference through spatie's own methods, and never touches a permission
 * the editor did not offer.
 */
final class RolePermissionWriter
{
    public function __construct(
        private readonly PermissionRegistrar $registrar,
    ) {}

    /**
     * @param  Model  $role  a role of the model spatie is configured with
     * @param  array<array-key, mixed>  $wanted  the editor's state
     * @param  list<string>  $offered  the keys the editor offered this role
     */
    public function apply(Model $role, array $wanted, array $offered): void
    {
        // The model is the host's own, so it is asked and not named. PHPStan reads the three checks too.
        if (! method_exists($role, 'permissions') || ! method_exists($role, 'givePermissionTo') || ! method_exists($role, 'revokePermissionTo')) {
            throw new InvalidArgumentException($role::class.' is no spatie role: it has no permissions(), givePermissionTo() or revokePermissionTo().');
        }

        // A user or a permission has the three methods too. Only a role of the class spatie is configured with is written to.
        if (! is_a($role, $this->registrar->getRoleClass())) {
            throw new InvalidArgumentException($role::class.' is no role: spatie is configured with '.$this->registrar->getRoleClass().'.');
        }

        // A permission row would be created at once, with nothing to link it to.
        if (! $role->exists) {
            throw new InvalidArgumentException($role::class.' is not saved: a role has to exist before its permissions are written.');
        }

        $guard = (string) $role->getAttribute('guard_name');
        $offered = array_fill_keys($offered, true);
        $wanted = array_values(array_unique(array_filter($wanted, fn (mixed $key): bool => is_string($key) && isset($offered[$key]))));

        $role->getConnection()->transaction(function () use ($role, $guard, $wanted, $offered): void {
            // Read from the table, not from a relation the model may have loaded earlier.
            $role->unsetRelation('permissions');
            $held = $role->permissions()->get();
            $heldIds = $held->modelKeys();

            // Everything is compared by row. Two keys can be one row on a database that compares names without case.
            $rows = $this->rows($wanted, $guard);
            $wantedIds = array_map(fn (Model $row): mixed => $row->getKey(), $rows);

            $give = array_values(array_filter($rows, fn (Model $row): bool => ! in_array($row->getKey(), $heldIds, true)));
            // A row of another guard is not this role's to give or to take, whatever its name.
            $revoke = $held->filter(fn (Model $row): bool => (string) $row->getAttribute('guard_name') === $guard && isset($offered[(string) $row->getAttribute('name')]) && ! in_array($row->getKey(), $wantedIds, true));

            if ($give !== []) {
                // Models, never names: spatie reads a string that looks like an id as an id, and looks a name up loosely.
                $role->givePermissionTo($give);
            }

            // Never with nothing to revoke: a null takes every permission off the role on spatie 6 and 7.
            if ($revoke->isNotEmpty()) {
                $role->revokePermissionTo($revoke);
            }

            // So the role's own "updated at" tells when its permissions last changed.
            if ($give !== [] || $revoke->isNotEmpty()) {
                $role->touch();
            }
        });

        // spatie forgets its cache inside give and revoke. That is before the commit when the page opened a transaction of its own.
        $role->getConnection()->afterCommit(fn () => $this->registrar->forgetCachedPermissions());
        $role->unsetRelation('permissions');
    }

    /**
     * Gives $copy every permission row $source holds, whatever its name or
     * guard: the rows the editor lists and the rows it does not. Nothing is
     * taken off either role.
     */
    public function copy(Model $source, Model $copy): void
    {
        $roleClass = $this->registrar->getRoleClass();

        if (! is_a($source, $roleClass) || ! is_a($copy, $roleClass) || ! method_exists($source, 'permissions') || ! method_exists($copy, 'permissions') || ! $source->exists || ! $copy->exists) {
            throw new InvalidArgumentException('A copy needs two saved roles of '.$roleClass.': got '.$source::class.' and '.$copy::class.'.');
        }

        $copy->getConnection()->transaction(function () use ($source, $copy): void {
            $source->unsetRelation('permissions');
            // The pivot rows themselves, not spatie's give: a row of another guard is copied too, and give refuses it.
            $copy->permissions()->syncWithoutDetaching($source->permissions()->get()->modelKeys());
        });

        $copy->getConnection()->afterCommit(fn () => $this->registrar->forgetCachedPermissions());
        $copy->unsetRelation('permissions');
    }

    /**
     * The permission row of each key, created on the role's guard where
     * there is none. Matched by exact name: spatie's own lookup compares
     * loosely, so "1e1" would find a row named "10".
     *
     * @param  list<string>  $keys
     *
     * @return list<Model>
     */
    private function rows(array $keys, string $guard): array
    {
        if ($keys === []) {
            return [];
        }

        $permissionClass = $this->registrar->getPermissionClass();
        $existing = [];

        foreach ($permissionClass::query()->where('guard_name', $guard)->whereIn('name', $keys)->get() as $row) {
            $existing[(string) $row->getAttribute('name')] = $row;
        }

        $rows = [];

        foreach ($keys as $key) {
            $rows[] = $existing[$key] ?? $this->create($permissionClass, $key, $guard);
        }

        return $rows;
    }

    /**
     * @param  class-string<Model>  $permissionClass
     */
    private function create(string $permissionClass, string $key, string $guard): Model
    {
        $query = $permissionClass::query();

        try {
            // A savepoint of its own, so a refused insert does not spoil the transaction around it.
            return $query->getConnection()->transaction(fn (): Model => $permissionClass::query()->create(['name' => $key, 'guard_name' => $guard]));
        } catch (UniqueConstraintViolationException $exception) {
            // The row is there after all: the database compares names without case, or another request created it a moment ago. A locking read, because a plain one inside a transaction that reads from a snapshot, as on MySQL, does not see a row committed since.
            return $permissionClass::query()->where('guard_name', $guard)->where('name', $key)->sharedLock()->first() ?? throw $exception;
        }
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Roles;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Contracts\Role;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

/**
 * Says who is a super admin and which role makes one: the role the config
 * names, by exactly that name, on whichever guard. Everything that has to
 * know asks here, so no two places disagree. Where no role is named, or
 * spatie's teams are on, nobody is one and the user is not looked at. It
 * keeps nothing: the config and the user's roles are read on every call.
 */
final class SuperAdmin
{
    public const ROLE_EXPECTED = 'the name of a role, or null';

    /**
     * The name the config holds, whatever else is on. Anything but a text,
     * and a blank one, is none.
     */
    public static function configured(): ?string
    {
        $role = config('fin-protector.super_admin.role');

        return is_string($role) && trim($role) !== '' ? $role : null;
    }

    /**
     * The name in force: null where none is configured, and with spatie's
     * teams on.
     */
    public static function role(): ?string
    {
        $role = self::configured();

        return $role !== null && ! app(PermissionRegistrar::class)->teams ? $role : null;
    }

    /**
     * Whether a name is the one in force, letter for letter.
     */
    public static function isName(mixed $name): bool
    {
        return is_string($name) && $name === self::role();
    }

    /**
     * By the name as it is stored: an accessor of the host's has no say, and
     * a role that was read without its name is no match and no exception.
     */
    public static function isRole(?Model $role): bool
    {
        return $role instanceof Role && self::isName($role->getAttributes()['name'] ?? null);
    }

    /**
     * Only a user model with spatie's trait can be one. A relation called
     * roles on any other model says nothing about spatie's roles. Spatie's
     * own question about a role is not asked, because it compares loosely
     * and splits a name at a pipe.
     */
    public static function holds(mixed $user): bool
    {
        if (self::role() === null || ! $user instanceof Model || ! in_array(HasRoles::class, class_uses_recursive($user), true)) {
            return false;
        }

        // Read through loadMissing(), because a user out of a list may not load a relation on its own.
        $roles = $user->loadMissing('roles')->getRelation('roles');

        return $roles instanceof Collection && $roles->contains(static fn (Model $role): bool => self::isRole($role));
    }

    /**
     * Whether the one who is signed in on the current panel is a super admin.
     */
    public static function isSignedIn(): bool
    {
        return self::role() !== null && self::holds(Filament::auth()->user());
    }

    /**
     * What is wrong with the setting, as [field, expected] pairs. Null, a
     * blank name and a setting left out name nobody and are no problem.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function problems(): array
    {
        $settings = config('fin-protector.super_admin');

        if ($settings === null) {
            return [];
        }

        if (! is_array($settings)) {
            return [['super_admin', 'array']];
        }

        $role = $settings['role'] ?? null;

        return $role === null || is_string($role) ? [] : [['super_admin.role', self::ROLE_EXPECTED]];
    }

    /**
     * The names under super_admin that are not role, which would otherwise
     * do nothing in silence.
     *
     * @return list<string>
     */
    public static function unknown(): array
    {
        $settings = config('fin-protector.super_admin');

        if (! is_array($settings)) {
            return [];
        }

        return array_map(strval(...), array_values(array_diff(array_keys($settings), ['role'])));
    }
}

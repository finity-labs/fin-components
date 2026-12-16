<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Access;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;

/**
 * The shape an app's existing role policy has: five methods, no replicate.
 */
class FiveMethodRolePolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('laravel-permission.role.viewAny');
    }

    public function view(Authorizable $user, Model $role): bool
    {
        return $user->can('laravel-permission.role.view');
    }

    public function create(Authorizable $user): bool
    {
        return $user->can('laravel-permission.role.create');
    }

    public function update(Authorizable $user, Model $role): bool
    {
        return $user->can('laravel-permission.role.update');
    }

    public function delete(Authorizable $user, Model $role): bool
    {
        return $user->can('laravel-permission.role.delete');
    }
}

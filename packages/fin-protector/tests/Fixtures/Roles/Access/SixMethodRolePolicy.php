<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Access;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;

class SixMethodRolePolicy extends FiveMethodRolePolicy
{
    public function replicate(Authorizable $user, Model $role): bool
    {
        return $user->can('laravel-permission.role.replicate');
    }
}

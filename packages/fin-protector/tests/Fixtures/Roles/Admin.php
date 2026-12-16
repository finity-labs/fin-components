<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * The user model of a second guard, on a table of its own.
 */
final class Admin extends Authenticatable
{
    use HasRoles;

    protected $table = 'admins';

    protected $guarded = [];

    protected string $guard_name = 'backoffice';
}

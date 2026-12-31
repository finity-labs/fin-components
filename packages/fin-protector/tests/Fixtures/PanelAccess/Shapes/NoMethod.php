<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A shape of a user model, for the reading of canAccessPanel().
 */
class NoMethod extends Authenticatable
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];
}

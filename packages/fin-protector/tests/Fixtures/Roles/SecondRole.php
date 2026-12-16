<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles;

use Spatie\Permission\Models\Role;

/**
 * A role model on a connection that is not the app's default.
 */
class SecondRole extends Role
{
    protected $connection = 'second';
}

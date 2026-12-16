<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles;

use Spatie\Permission\Models\Permission;

/**
 * A permission model on a connection that is not the app's default.
 */
class SecondPermission extends Permission
{
    protected $connection = 'second';
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles;

use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Permission\Models\Role;

/**
 * A host's own role model that is soft-deleted.
 */
class SoftRole extends Role
{
    use SoftDeletes;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * An app's user model that is soft-deleted, on a table of its own. A test
 * makes the table and drops it: an address in it is not unique, and it has
 * a phone that Filament's command for a new user does not ask for.
 */
class Member extends Authenticatable
{
    use HasRoles;
    use SoftDeletes;

    public $timestamps = false;

    protected $table = 'fin_protector_members';

    protected $guarded = [];

    protected string $guard_name = 'web';
}

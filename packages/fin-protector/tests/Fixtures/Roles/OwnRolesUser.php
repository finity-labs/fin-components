<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Models\Role;

/**
 * A user model without spatie's trait, whose own roles() gives spatie's
 * roles all the same.
 */
final class OwnRolesUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'model_has_roles', 'model_id', 'role_id')->withPivotValue('model_type', self::class);
    }
}

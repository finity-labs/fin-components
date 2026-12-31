<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A shape of a user model, for the reading of canAccessPanel().
 */
class TraitInForce extends Authenticatable implements FilamentUser
{
    use HasPanelAccess;
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];
}

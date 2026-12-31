<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Two traits with the method: the other package's is taken.
 */
class InsteadOfTheirs extends Authenticatable implements FilamentUser
{
    use HasPanelAccess, OthersTrait {
        OthersTrait::canAccessPanel insteadof HasPanelAccess;
    }
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];
}

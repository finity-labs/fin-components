<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Two traits with the helper: the other package's is taken, and the model's
 * own method calls it.
 */
class InsteadOfTheirHelper extends Authenticatable implements FilamentUser
{
    use HasPanelAccess, OthersHelperTrait {
        OthersHelperTrait::hasPanelPermission insteadof HasPanelAccess;
    }
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasPanelPermission($panel);
    }
}

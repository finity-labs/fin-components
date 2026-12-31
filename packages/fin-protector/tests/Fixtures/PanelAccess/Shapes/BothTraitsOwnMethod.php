<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Two traits with the method, and the model's own stands in for both.
 */
class BothTraitsOwnMethod extends Authenticatable implements FilamentUser
{
    use HasPanelAccess, OthersTrait {
        HasPanelAccess::canAccessPanel insteadof OthersTrait;
        OthersTrait::canAccessPanel as theirsCanAccessPanel;
    }
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->theirsCanAccessPanel($panel) && $this->hasPanelPermission($panel);
    }
}

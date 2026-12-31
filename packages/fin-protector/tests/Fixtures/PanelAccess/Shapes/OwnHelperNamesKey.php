<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A helper of its own under the trait's name, in a method that also names
 * the front panel's key as text.
 */
class OwnHelperNamesKey extends Authenticatable implements FilamentUser
{
    use HasPanelAccess;
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasPanelPermission($panel) && $this->can('front-panel.access');
    }

    public function hasPanelPermission(Panel $panel): bool
    {
        return $this->name !== 'Blocked';
    }
}

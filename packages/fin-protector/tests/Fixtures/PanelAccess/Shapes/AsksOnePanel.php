<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * The trait, and a method of its own that calls the trait's helper for the
 * panel front and answers every other panel itself, with a yes.
 */
class AsksOnePanel extends Authenticatable implements FilamentUser
{
    use HasPanelAccess;
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'front') {
            return $this->hasPanelPermission($panel);
        }

        return true;
    }
}

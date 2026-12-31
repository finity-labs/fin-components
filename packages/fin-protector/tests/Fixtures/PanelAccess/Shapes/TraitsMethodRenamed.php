<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * The trait's method taken under another name, and a method of the model's
 * own that calls it under that name beside a condition.
 */
class TraitsMethodRenamed extends Authenticatable implements FilamentUser
{
    use HasPanelAccess {
        canAccessPanel as canAccessPanelByRole;
    }
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->name !== 'Blocked' && $this->canAccessPanelByRole($panel);
    }
}

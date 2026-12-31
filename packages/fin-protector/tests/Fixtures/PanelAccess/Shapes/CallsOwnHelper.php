<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * The trait, a method of its own that calls the helper, and a helper of its
 * own under the trait's name. PHP calls the model's, which lets in by the
 * user's name.
 */
class CallsOwnHelper extends Authenticatable implements FilamentUser
{
    use HasPanelAccess;
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasPanelPermission($panel);
    }

    public function hasPanelPermission(Panel $panel): bool
    {
        return $this->name === 'Trusted';
    }
}

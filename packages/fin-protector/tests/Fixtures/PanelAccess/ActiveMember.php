<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A rule of the app's own beside the permission: the name must not be "Blocked".
 */
final class ActiveMember extends Authenticatable implements FilamentUser
{
    use HasPanelAccess;
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->name !== 'Blocked' && $this->hasPanelPermission($panel);
    }
}

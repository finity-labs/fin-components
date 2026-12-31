<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use LogicException;
use Spatie\Permission\Traits\HasRoles;

/**
 * A shape of a user model whose method says so when it is called: the
 * reading of canAccessPanel() calls nothing.
 */
class ThrowsWhenAsked extends Authenticatable implements FilamentUser
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        throw new LogicException('canAccessPanel() was called.');
    }
}

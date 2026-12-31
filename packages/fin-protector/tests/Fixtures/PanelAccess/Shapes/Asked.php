<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user model whose own rule lets everyone in and counts how often it was
 * asked.
 */
class Asked extends Authenticatable implements FilamentUser
{
    use HasRoles;

    public static int $times = 0;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        self::$times++;

        return true;
    }
}

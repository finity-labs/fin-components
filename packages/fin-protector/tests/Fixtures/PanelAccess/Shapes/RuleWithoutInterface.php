<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user model whose own rule lets everyone in, without Filament's
 * interface: Filament never asks it.
 */
class RuleWithoutInterface extends Authenticatable
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}

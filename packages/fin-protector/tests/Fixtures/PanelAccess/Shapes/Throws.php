<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use RuntimeException;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user model whose own rule throws for one user, as a rule that needs a
 * request does in a command.
 */
class Throws extends Authenticatable implements FilamentUser
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->name === 'Boom') {
            throw new RuntimeException('no request here');
        }

        return true;
    }
}

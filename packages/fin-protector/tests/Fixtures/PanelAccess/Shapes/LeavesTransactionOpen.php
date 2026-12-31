<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use RuntimeException;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user model whose own rule begins a transaction and leaves it open: it
 * throws for one user, and returns for every other.
 */
class LeavesTransactionOpen extends Authenticatable implements FilamentUser
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        $this->getConnection()->beginTransaction();

        if ($this->name === 'Boom') {
            throw new RuntimeException('no request here');
        }

        return true;
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use RuntimeException;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user model whose own rule writes to the user and then throws for one
 * of them.
 */
class WritesThenThrows extends Authenticatable implements FilamentUser
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        $this->forceFill(['remember_token' => 'seen'])->save();

        if ($this->name === 'Boom') {
            throw new RuntimeException('no request here');
        }

        return true;
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user model whose own rule writes: it changes the user and adds another.
 */
class Writes extends Authenticatable implements FilamentUser
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        $this->forceFill(['remember_token' => 'seen'])->save();
        static::query()->create(['name' => 'made by the method', 'email' => uniqid().'@made.test']);

        return true;
    }
}

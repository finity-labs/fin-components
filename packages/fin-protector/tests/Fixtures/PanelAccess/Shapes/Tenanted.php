<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user model with a global scope that needs something a command does not
 * have: with no tenant set, its own query finds no user at all.
 */
class Tenanted extends Authenticatable implements FilamentUser
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', static fn (Builder $query): Builder => $query->where('name', config('app.tenant', '')));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}

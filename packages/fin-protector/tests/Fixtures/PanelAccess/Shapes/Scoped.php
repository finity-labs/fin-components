<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user model with a global scope: a user named "Hidden" is never found.
 */
class Scoped extends Authenticatable implements FilamentUser
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope('named', static fn (Builder $query): Builder => $query->where('name', '!=', 'Hidden'));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}

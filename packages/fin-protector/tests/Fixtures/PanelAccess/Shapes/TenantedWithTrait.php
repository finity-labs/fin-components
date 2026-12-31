<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Models\Contracts\FilamentUser;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A user model with the trait in force and a global scope that finds no
 * user where no tenant is set, as in a command.
 */
class TenantedWithTrait extends Authenticatable implements FilamentUser
{
    use HasPanelAccess;
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', static fn (Builder $query): Builder => $query->where('name', config('app.tenant', '')));
    }
}

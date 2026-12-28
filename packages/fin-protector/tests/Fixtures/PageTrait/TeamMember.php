<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;

/**
 * The user model of the panel with tenants. Every thing is a tenant of
 * every member.
 */
final class TeamMember extends Authenticatable implements FilamentUser, HasTenants
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    protected string $guard_name = 'members';

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function getTenants(Panel $panel): Collection
    {
        return Thing::query()->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return true;
    }
}

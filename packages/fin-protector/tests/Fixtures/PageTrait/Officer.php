<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * The user model of the backoffice guard. It reads the table the harness's
 * user reads, so one id is a user of each.
 */
final class Officer extends Authenticatable implements FilamentUser
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    protected string $guard_name = 'backoffice';

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}

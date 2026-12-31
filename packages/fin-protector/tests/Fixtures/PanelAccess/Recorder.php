<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Writes down who asked, about which panel, what the app's default guard
 * was then, and what the permission alone answered.
 */
final class Recorder extends Authenticatable implements FilamentUser
{
    use HasPanelAccess;
    use HasRoles;

    /** @var list<string> */
    public static array $asked = [];

    protected $table = 'users';

    protected $guarded = [];

    public function canAccessPanel(Panel $panel): bool
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1] ?? [];

        self::$asked[] = implode(' | ', [
            class_basename($caller['class'] ?? '?').'::'.($caller['function'] ?? '?'),
            'panel='.$panel->getId(),
            'default='.config('auth.defaults.guard'),
            'answer='.var_export($this->hasPanelPermission($panel), true),
        ]);

        return $this->hasPanelPermission($panel);
    }
}

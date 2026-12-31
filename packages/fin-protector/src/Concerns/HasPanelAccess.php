<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Concerns;

use Filament\Panel;
use FinityLabs\FinProtector\Registry\PanelAccess;

/**
 * Lets a user into a panel who holds that panel's access permission, on
 * the panel's guard. For a user model that implements Filament's
 * FilamentUser. A model that writes canAccessPanel() itself stands in the
 * trait's place, and asks for the permission with
 * $this->hasPanelPermission($panel).
 */
trait HasPanelAccess
{
    public function canAccessPanel(Panel $panel): bool
    {
        // The reader is asked and not $this->hasPanelPermission(), so a method of that name on the model opens nothing by itself.
        return app(PanelAccess::class)->allows($this, $panel);
    }

    /**
     * Whether this user holds the panel's access permission: the permission
     * alone. A panel that asks for none lets everyone in.
     */
    public function hasPanelPermission(Panel $panel): bool
    {
        return app(PanelAccess::class)->allows($this, $panel);
    }

    /**
     * The key of the panel's access permission, as the role editor shows
     * it. Null for a panel that asks for none.
     */
    public function panelPermissionKey(Panel $panel): ?string
    {
        return app(PanelAccess::class)->key($panel);
    }
}

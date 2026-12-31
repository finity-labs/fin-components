<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Panel;

/**
 * A child with a method of its own that calls the helper. The helper in
 * force is its parent's own, which lets in by the user's name.
 */
class ChildCallsParentsHelper extends CallsOwnHelper
{
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->name !== 'Blocked' && $this->hasPanelPermission($panel);
    }
}

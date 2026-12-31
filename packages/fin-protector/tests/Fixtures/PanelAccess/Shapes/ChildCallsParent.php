<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Panel;

/**
 * A shape of a user model, for the reading of canAccessPanel().
 */
class ChildCallsParent extends TraitInForce
{
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->name !== 'Blocked' && parent::canAccessPanel($panel);
    }
}

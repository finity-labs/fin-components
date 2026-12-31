<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Panel;

/**
 * A child of a model with the trait. Its method asks the helper for the
 * panel front and hands every other panel on to the trait's method. The
 * helper is the child's own, which lets in by the user's name.
 */
class HelperForOnePanel extends TraitInForce
{
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'front') {
            return $this->hasPanelPermission($panel);
        }

        return parent::canAccessPanel($panel);
    }

    public function hasPanelPermission(Panel $panel): bool
    {
        return $this->name === 'Trusted';
    }
}

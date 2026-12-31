<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Panel;

/**
 * A child of a model with the trait. Its method lets in by the user's name,
 * and hands everyone else on to the trait's method.
 */
class ChildOverrulesParent extends TraitInForce
{
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->name === 'Trusted' || parent::canAccessPanel($panel);
    }
}

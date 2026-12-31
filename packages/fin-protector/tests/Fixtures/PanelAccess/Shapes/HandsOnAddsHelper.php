<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Panel;

/**
 * A child whose method hands on to its parent's, which calls the helper.
 * The child adds a helper of its own, which lets in by the user's name.
 */
class HandsOnAddsHelper extends CallsHelper
{
    public function canAccessPanel(Panel $panel): bool
    {
        return parent::canAccessPanel($panel);
    }

    public function hasPanelPermission(Panel $panel): bool
    {
        return $this->name === 'Trusted';
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Panel;

/**
 * Another package's trait that also answers canAccessPanel().
 */
trait OthersTrait
{
    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}

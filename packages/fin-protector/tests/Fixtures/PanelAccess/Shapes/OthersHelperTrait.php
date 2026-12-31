<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Panel;

/**
 * Another package's trait that also brings hasPanelPermission(). Its helper
 * lets in by the user's name.
 */
trait OthersHelperTrait
{
    public function hasPanelPermission(Panel $panel): bool
    {
        return $this->name === 'Trusted';
    }
}

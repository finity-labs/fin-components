<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes;

use Filament\Panel;

/**
 * A child of a model whose own method calls the trait's helper. It adds a
 * helper of its own and nothing else, which lets in by the user's name.
 */
class ChildAddsHelper extends CallsHelper
{
    public function hasPanelPermission(Panel $panel): bool
    {
        return $this->name === 'Trusted';
    }
}

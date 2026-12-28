<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;

/**
 * A rule of its own, and no trait.
 */
class HasRule extends Page
{
    public static function canAccess(): bool
    {
        return auth()->id() === 1;
    }
}

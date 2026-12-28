<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;

/**
 * Filament's own yes handed on.
 */
class HandsOpenOn extends Page
{
    public static function canAccess(): bool
    {
        return parent::canAccess();
    }
}

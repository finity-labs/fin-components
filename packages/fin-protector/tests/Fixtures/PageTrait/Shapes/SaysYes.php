<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;

/**
 * Yes to everybody.
 */
class SaysYes extends Page
{
    public static function canAccess(): bool
    {
        return true;
    }
}

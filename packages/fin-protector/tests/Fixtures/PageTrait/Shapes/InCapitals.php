<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * PHP reads a method's name in any capitals.
 */
class InCapitals extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return static::HASPERMISSION();
    }
}

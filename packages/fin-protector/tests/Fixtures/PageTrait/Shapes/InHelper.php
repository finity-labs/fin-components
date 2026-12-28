<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A known limit: the question stands in a method of its own that this one asks.
 */
class InHelper extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return self::isAllowed();
    }

    private static function isAllowed(): bool
    {
        return static::hasPermission();
    }
}

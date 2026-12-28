<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The ability in a constant of the class.
 */
class ByConstant extends Page
{
    use RequiresPermission;

    public const VIEW = 'view';

    public static function canAccess(): bool
    {
        return static::hasPermission(self::VIEW);
    }
}

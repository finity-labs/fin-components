<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * Another ability in a constant of the class.
 */
class OnlyExportByConstant extends Page
{
    use RequiresPermission;

    public const EXPORT = 'export';

    public static function canAccess(): bool
    {
        return static::hasPermission(self::EXPORT);
    }
}

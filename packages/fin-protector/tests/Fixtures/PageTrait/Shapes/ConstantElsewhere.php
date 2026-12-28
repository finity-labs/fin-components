<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A known limit: another class's constant is not read.
 */
class ConstantElsewhere extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return static::hasPermission(OnlyExportByConstant::EXPORT);
    }
}

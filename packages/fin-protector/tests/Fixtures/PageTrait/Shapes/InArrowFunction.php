<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The question stands in a function of its own.
 */
class InArrowFunction extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return collect([1])->every(fn (): bool => static::hasPermission());
    }
}

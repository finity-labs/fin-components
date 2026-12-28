<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A known limit: what a variable holds is not read.
 */
class ByVariable extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        $ability = 'export';

        return static::hasPermission($ability);
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * It asks for another ability, after a comment and a line break.
 */
class OnlyExportOnItsOwnLine extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return static::hasPermission(
            // 'view'
            'export',
        );
    }
}

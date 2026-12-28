<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The question stands in a comment.
 */
class OnlyInComment extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        // return static::hasPermission();
        return auth()->id() === 1;
    }
}

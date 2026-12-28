<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait's own method under another name.
 */
class UnderAnotherName extends Page
{
    use RequiresPermission {
        canAccess as protected asksPermission;
    }

    public static function canAccess(): bool
    {
        return static::asksPermission() && auth()->check();
    }
}

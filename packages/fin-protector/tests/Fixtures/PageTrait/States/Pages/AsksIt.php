<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait, and a rule of its own that asks it.
 */
class AsksIt extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return static::hasPermission() && auth()->id() === 1;
    }
}

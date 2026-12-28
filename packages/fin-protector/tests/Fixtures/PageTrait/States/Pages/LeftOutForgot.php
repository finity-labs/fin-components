<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * Left out by the config, and its own rule forgets the trait.
 */
class LeftOutForgot extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return auth()->id() === 1;
    }
}

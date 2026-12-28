<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait, and a rule of its own that forgets it.
 */
class Forgot extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return auth()->id() === 1;
    }
}

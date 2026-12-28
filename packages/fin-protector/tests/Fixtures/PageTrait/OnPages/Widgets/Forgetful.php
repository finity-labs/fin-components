<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait, and a check of its own that never asks it.
 */
class Forgetful extends Widget
{
    use RequiresPermission;

    public static function canView(): bool
    {
        return true;
    }
}

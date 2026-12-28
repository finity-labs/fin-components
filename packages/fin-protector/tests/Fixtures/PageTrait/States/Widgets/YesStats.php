<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Listed, and its own method shows it to everybody.
 */
#[Permissions]
class YesStats extends Widget
{
    public static function canView(): bool
    {
        return true;
    }
}

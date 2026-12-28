<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Listed, with a rule in a method nobody asks of a widget.
 */
#[Permissions]
class StatsWithAccess extends Widget
{
    public static function canAccess(): bool
    {
        return auth()->id() === 1;
    }
}

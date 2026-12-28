<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Listed, with a rule of its own that names no key.
 */
#[Permissions]
class RuleStats extends Widget
{
    public static function canView(): bool
    {
        return auth()->id() === 1;
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A known limit: the answer is turned round.
 */
class TurnedRound extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return ! static::hasPermission();
    }
}

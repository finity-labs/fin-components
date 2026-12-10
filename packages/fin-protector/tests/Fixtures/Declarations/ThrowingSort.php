<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Widgets\Widget;
use RuntimeException;

/**
 * Throws when a panel sorts its widget list.
 */
class ThrowingSort extends Widget
{
    public static function getSort(): int
    {
        throw new RuntimeException('sort failed');
    }
}

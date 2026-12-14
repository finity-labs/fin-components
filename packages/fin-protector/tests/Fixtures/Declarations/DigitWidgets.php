<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;

/**
 * Lists, next to one real widget, a name made only of digits. It is text,
 * so it gets as far as an array's key, where PHP makes a number of it.
 */
class DigitWidgets extends Resource
{
    protected static ?string $model = Thing::class;

    public static function getWidgets(): array
    {
        return ['123', PostStats::class];
    }
}

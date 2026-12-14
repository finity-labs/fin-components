<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use stdClass;

/**
 * Lists, next to one real widget, four things that are no class name.
 */
class OddWidgets extends Resource
{
    protected static ?string $model = Thing::class;

    public static function getWidgets(): array
    {
        return [123, null, [PostStats::class], new stdClass, PostStats::class];
    }
}

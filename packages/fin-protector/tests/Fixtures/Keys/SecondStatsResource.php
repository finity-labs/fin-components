<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Keys;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use UnitEnum;

/**
 * A second resource that shows the widget of PostResource, under a
 * navigation group of its own.
 */
class SecondStatsResource extends Resource
{
    protected static ?string $model = Thing::class;

    protected static string|UnitEnum|null $navigationGroup = 'Numbers';

    public static function getWidgets(): array
    {
        return [PostStats::class];
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\ResourceStats;

/**
 * A resource without the trait, with a closed widget on its list.
 */
class ThingsResource extends Resource
{
    protected static ?string $model = Thing::class;

    protected static ?string $slug = 'plain-things';

    public static function getPages(): array
    {
        return ['index' => ListThings::route('/')];
    }

    public static function getWidgets(): array
    {
        return [ResourceStats::class];
    }
}

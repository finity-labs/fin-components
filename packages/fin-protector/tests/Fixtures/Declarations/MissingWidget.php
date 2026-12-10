<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * Lists a widget class that does not exist.
 */
class MissingWidget extends Resource
{
    protected static ?string $model = Thing::class;

    public static function getWidgets(): array
    {
        return ['Nowhere\\Widgets\\Ghost'];
    }
}

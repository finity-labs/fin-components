<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use RuntimeException;

/**
 * Throws when asked for its pages.
 */
class ThrowingPages extends Resource
{
    protected static ?string $model = Thing::class;

    public static function getPages(): array
    {
        throw new RuntimeException('pages failed');
    }
}

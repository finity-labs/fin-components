<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Keys;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use UnitEnum;

/**
 * A navigation group written as a translation key.
 */
class TranslatedGroupResource extends Resource
{
    protected static ?string $model = Thing::class;

    protected static string|UnitEnum|null $navigationGroup = 'permissions.stock';
}

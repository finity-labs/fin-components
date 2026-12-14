<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * The values of DigitAbilities through the static method.
 */
class DigitAbilitiesByMethod extends Resource
{
    protected static ?string $model = Thing::class;

    /** @return list<string> */
    public static function getPermissionAdd(): array
    {
        return ['123', '007', 'publish'];
    }
}

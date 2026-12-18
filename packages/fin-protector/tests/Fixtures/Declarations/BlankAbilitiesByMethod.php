<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * The values of BlankAbilities through the static methods.
 */
class BlankAbilitiesByMethod extends Resource
{
    protected static ?string $model = Thing::class;

    /** @return list<string> */
    public static function getPermissionAdd(): array
    {
        return [' ', 'publish'];
    }

    /** @return list<string> */
    public static function getPermissionOnly(): array
    {
        return ["\t", 'viewAny'];
    }

    /** @return array<string, string> */
    public static function getPermissionKeys(): array
    {
        return ['  ' => 'thing.blank', 'viewAny' => ' '];
    }
}

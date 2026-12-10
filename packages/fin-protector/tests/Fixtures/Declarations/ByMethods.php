<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * The values of ByAttribute through the static methods. Imports nothing from
 * the package.
 */
class ByMethods extends Resource
{
    protected static ?string $model = Thing::class;

    /** @return array<string, string> */
    public static function getPermissionAdd(): array
    {
        return ['publish' => 'Publish post'];
    }

    /** @return list<string> */
    public static function getPermissionExcept(): array
    {
        return ['delete'];
    }

    public static function getPermissionGroup(): string
    {
        return 'Blog';
    }

    public static function getPermissionLabel(): string
    {
        return 'Posts';
    }

    public static function getPermissionDescription(): string
    {
        return 'Articles';
    }

    public static function getPermissionKey(): string
    {
        return 'post';
    }
}

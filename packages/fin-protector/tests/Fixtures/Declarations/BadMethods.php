<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use RuntimeException;

/**
 * Five methods with the right names, each wrong in its own way.
 */
class BadMethods extends Resource
{
    protected static ?string $model = Thing::class;

    public function getPermissionGroup(): string
    {
        return 'not static';
    }

    protected static function getPermissionLabel(): string
    {
        return 'not public';
    }

    public static function getPermissionKey(string $needed): string
    {
        return $needed;
    }

    /** @return array<string, string> */
    public static function getPermissionAdd(): array
    {
        throw new RuntimeException('boom');
    }

    public static function getPermissionOnly(): string
    {
        return 'viewAny';
    }
}

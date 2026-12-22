<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * Pins its key to an empty text through the static method.
 */
class BlankKeyByMethod extends Resource
{
    protected static ?string $model = Thing::class;

    public static function getPermissionKey(): string
    {
        return '';
    }

    public static function getPermissionLabel(): string
    {
        return 'Things';
    }
}

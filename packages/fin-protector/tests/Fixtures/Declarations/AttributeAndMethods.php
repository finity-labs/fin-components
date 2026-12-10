<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * Both forms in one class. The methods cover add and group; label only comes
 * from the attribute.
 */
#[Permissions(add: ['publish'], group: 'From attribute', label: 'From attribute')]
class AttributeAndMethods extends Resource
{
    protected static ?string $model = Thing::class;

    /** @return array<string, string> */
    public static function getPermissionAdd(): array
    {
        return ['export' => 'Export'];
    }

    public static function getPermissionGroup(): string
    {
        return 'From method';
    }
}

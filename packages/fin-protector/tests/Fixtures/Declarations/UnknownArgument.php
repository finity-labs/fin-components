<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * Written for a later version: one argument this version does not know.
 */
#[Permissions(add: ['publish'], future: ['x'], group: 'Blog')]
class UnknownArgument extends Resource
{
    protected static ?string $model = Thing::class;
}

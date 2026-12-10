<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * A string where a list belongs, a list where a string belongs, and a number
 * inside a list.
 */
#[Permissions(add: 'publish', group: ['Blog'], only: ['viewAny', 7])]
class WrongTypes extends Resource
{
    protected static ?string $model = Thing::class;
}

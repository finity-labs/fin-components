<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use Nowhere\Labels;

/**
 * An argument PHP cannot evaluate: the constant's class does not exist.
 */
#[Permissions(group: Labels::BLOG)]
class UnreadableArgument extends Resource
{
    protected static ?string $model = Thing::class;
}

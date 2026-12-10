<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * The attribute twice. The first is the one read.
 */
#[Permissions(add: ['publish'])]
#[Permissions(group: 'Twice')]
class Repeated extends Resource
{
    protected static ?string $model = Thing::class;
}

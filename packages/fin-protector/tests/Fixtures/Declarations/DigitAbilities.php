<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * Adds two abilities named only with digits next to one with a name.
 */
#[Permissions(add: ['123', '007', 'publish'])]
class DigitAbilities extends Resource
{
    protected static ?string $model = Thing::class;
}

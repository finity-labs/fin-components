<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * Pins its key to text made only of blanks.
 */
#[Permissions(key: '  ', label: 'Things')]
class BlankKey extends Resource
{
    protected static ?string $model = Thing::class;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * Names two abilities the class does not have: restore, because the model
 * has no soft deletes, and a typo.
 */
#[Permissions(only: ['viewAny', 'restore'], except: ['publsh'])]
class UnknownAbilities extends Resource
{
    protected static ?string $model = Thing::class;
}

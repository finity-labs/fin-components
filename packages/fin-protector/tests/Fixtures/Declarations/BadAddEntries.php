<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * Two entries under add that are neither an ability nor ability => label,
 * next to two that are.
 */
#[Permissions(add: ['publish', 7, 'export' => ['Export'], 'archive' => 'Archive'])]
class BadAddEntries extends Resource
{
    protected static ?string $model = Thing::class;
}

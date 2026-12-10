<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Keys;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use Spatie\Permission\Models\Role;

/**
 * Pins the base, and gives one ability an exact key.
 */
#[Permissions(key: 'role', keys: ['deleteAny' => 'roles:purge', 'export' => 'never-offered'])]
class PinnedRoleResource extends Resource
{
    protected static ?string $model = Role::class;
}

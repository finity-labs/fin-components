<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resources\Roles;

use Filament\Resources\Resource;
use Spatie\Permission\Models\Role;

/**
 * The app's own resource on a model that lives in a package.
 */
class RoleResource extends Resource
{
    protected static ?string $model = Role::class;
}

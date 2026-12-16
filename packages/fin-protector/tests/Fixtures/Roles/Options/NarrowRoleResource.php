<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Options;

use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A host's own role screen. It keeps one role out of sight and counts a
 * role's holders its own way.
 */
class NarrowRoleResource extends RoleResource
{
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('name', '!=', 'super_admin');
    }

    public static function withHolderCount(Builder $query): Builder
    {
        return parent::withHolderCount($query)->selectRaw('1 as counted_by_host');
    }

    public static function holderCount(Model $role): int
    {
        return 7;
    }
}

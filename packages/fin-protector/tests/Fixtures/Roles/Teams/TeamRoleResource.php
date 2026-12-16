<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Teams;

use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use Illuminate\Database\Eloquent\Builder;

/**
 * A host that handles spatie's teams itself: its own class switches the
 * refusal off and narrows the one query to the team of the request.
 */
class TeamRoleResource extends RoleResource
{
    public static function refusesTeams(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where((string) config('permission.column_names.team_foreign_key'), getPermissionsTeamId());
    }
}

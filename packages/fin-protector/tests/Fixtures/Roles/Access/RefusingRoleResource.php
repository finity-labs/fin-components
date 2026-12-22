<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Access;

use FinityLabs\FinProtector\Resources\Roles\RoleResource;

/**
 * The screen under its teams refusal, on tables that have no team columns:
 * with spatie's own switch on, every permission check would ask for them.
 */
class RefusingRoleResource extends RoleResource
{
    public static function refusesTeams(): bool
    {
        return true;
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Teams;

use Illuminate\Database\Eloquent\Model;

/**
 * A Filament tenant that has nothing to do with spatie's teams.
 */
final class Team extends Model
{
    protected $table = 'teams';

    protected $guarded = [];
}

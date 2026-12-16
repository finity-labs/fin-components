<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Pages;

use Closure;
use FinityLabs\FinProtector\Resources\Roles\Pages\CreateRole;

/**
 * A host's create page whose hook a test fills in.
 */
class HookedCreateRole extends CreateRole
{
    public static ?Closure $onAfterCreate = null;

    protected function afterCreate(): void
    {
        if (static::$onAfterCreate !== null) {
            (static::$onAfterCreate)($this->getRecord());
        }
    }
}

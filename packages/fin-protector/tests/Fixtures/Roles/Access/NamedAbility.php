<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Access;

/**
 * Abilities as an enum with no values: Filament reads such a case by its
 * name, so the cases are written as the policy methods are.
 */
enum NamedAbility
{
    case viewAny;
    case replicate;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Access;

/**
 * Abilities as a backed enum: Filament reads such a case by its value.
 */
enum BackedAbility: string
{
    case List = 'viewAny';
    case Copy = 'replicate';
}

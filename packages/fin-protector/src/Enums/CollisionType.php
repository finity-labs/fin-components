<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * The ways two sources can claim one permission. Never stored, so
 * string-backed.
 */
enum CollisionType: string
{
    /** Two different sources built or declared the same key. */
    case SameKey = 'same-key';

    /** Two keys differ only by case. */
    case CaseOnly = 'case-only';

    /**
     * A key is also the name of an ability. spatie answers a Gate ability
     * with the permission of the same name, so whoever holds this
     * permission passes that ability's policy check on every model that has
     * the ability, whatever the policy says.
     */
    case AbilityName = 'ability-name';
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * Why one ability is not covered by the model's policy. Never stored, so
 * string-backed.
 */
enum PolicyGap: string
{
    /** The policy has no method for the ability. */
    case MissingMethod = 'missing-method';

    /** The method does not name the key. */
    case KeyNotNamed = 'key-not-named';
}

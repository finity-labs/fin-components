<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * How a call that registers a policy stands in the provider the generator
 * writes, and how that provider's entry stands in the provider list. Never
 * stored, so string-backed.
 */
enum RegistrationState: string
{
    /** It is not there, and the run writes it. */
    case Due = 'due';

    /** It is there already, in any spelling. */
    case There = 'there';

    /** The provider registers another policy for the model: the call is left alone. */
    case Another = 'another';

    /** It is due and cannot be written, and the plan says why. */
    case Blocked = 'blocked';
}

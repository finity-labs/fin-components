<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * What decides a resource's abilities. Never stored, so string-backed.
 */
enum PolicyState: string
{
    /** The model has no policy. */
    case None = 'none';

    /** Every offered ability has a policy method that names its key. */
    case Policy = 'policy';

    /** At least one offered ability is not covered. */
    case Custom = 'custom';
}

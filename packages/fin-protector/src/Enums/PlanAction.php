<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * What a run of the generator does for one model. Never stored, so
 * string-backed.
 */
enum PlanAction: string
{
    /** A new policy file is written. */
    case Create = 'create';

    /** Methods are added to a policy file that is there. */
    case Add = 'add';

    /** Methods of a policy file are written again, where the run forces it. */
    case Replace = 'replace';

    /** The policy is as it should be, or is one the run reports on and does not edit. */
    case Keep = 'keep';

    /** Nothing is written, and the plan says why. */
    case Skip = 'skip';
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * Whose policy Laravel has in force for a model, as the generator reads it
 * before it writes anything. Never stored, so string-backed.
 */
enum PolicyOwnership: string
{
    /** Laravel gives no policy for the model. */
    case None = 'none';

    /** The model's own: registered for it alone, named by its attribute, at its target, or named after it beside or below it. */
    case Own = 'own';

    /** The old policy of a moved model: it has the model's name, and no model it is named for exists. */
    case StillAnswering = 'still-answering';

    /** Another model's: named for a model that exists, or registered for a class that is no parent of this model. */
    case Namesake = 'namesake';

    /** A parent's: registered for a parent class of the model, or named by a parent's attribute. */
    case Parent = 'parent';

    /** Nobody's in particular: registered for more than one class, the policy of more than one model, or placed by no rule and given for more than one model. */
    case Shared = 'shared';

    /** In force for this one model and placed by no rule: registered for nothing, named by no attribute, not at the target, and named after no model. */
    case Unplaced = 'unplaced';
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * What a policy's method does, as far as its tokens tell. Asked of a method
 * that does not name its key. Never stored, so string-backed.
 */
enum MethodShape: string
{
    /** One check of one key on the acting user, and nothing else. */
    case OneCheck = 'one-check';

    /** Yes to everyone: the method returns true, and nothing else. */
    case Yes = 'yes';

    /** Anything else: a rule of the developer's own, a key kept in a constant, a method with no body. */
    case Other = 'other';
}

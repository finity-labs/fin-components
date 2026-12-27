<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * How much a finding of the check weighs, the worst first. Never stored, so
 * string-backed.
 */
enum CheckLevel: string
{
    /** An open door, or a policy that cannot do its work: the run fails. */
    case Error = 'error';

    /** A mistake that leaves something closed or unlisted, or a line that does nothing: a strict run fails. */
    case Warning = 'warning';

    /** Something to know. No run fails over it. */
    case Note = 'note';

    /**
     * The word a line of this level starts with.
     */
    public function word(): string
    {
        return match ($this) {
            self::Error => 'Error',
            self::Warning => 'Warning',
            self::Note => 'Note',
        };
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * Whether the check of a page or a widget asks for the permission its box
 * gives, as far as its source tells. Never stored, so string-backed.
 */
enum AccessState: string
{
    /** The trait asks, or a method of the class's own asks the trait or names the key. */
    case Checked = 'checked';

    /** A check of its own that does not ask for the permission. */
    case OwnRule = 'own-rule';

    /** It has the trait, and a method in its place asks nothing of it. */
    case TraitReplaced = 'trait-replaced';

    /** No check: Filament's own method decides, or one that says yes to everybody. */
    case Open = 'open';
}

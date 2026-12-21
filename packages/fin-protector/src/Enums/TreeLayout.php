<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * How the role editor draws its permission tree. Never stored, so
 * string-backed.
 */
enum TreeLayout: string
{
    case Matrix = 'matrix';
    case List = 'list';
    case Cards = 'cards';
}

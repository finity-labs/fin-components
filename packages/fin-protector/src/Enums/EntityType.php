<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * What kind of class an entry is about. Never stored, so string-backed.
 */
enum EntityType: string
{
    case Resource = 'resource';
    case Page = 'page';
    case Widget = 'widget';
}

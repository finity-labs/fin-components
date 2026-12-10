<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Contracts;

use FinityLabs\FinProtector\Data\DiscoveryResult;

/**
 * Finds what has permissions. A host's class takes the package's own
 * discovery as a constructor argument and returns its result changed.
 */
interface DiscoversPermissions
{
    public function discover(): DiscoveryResult;
}

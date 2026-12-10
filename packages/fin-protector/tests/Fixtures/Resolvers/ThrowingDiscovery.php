<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use RuntimeException;

/**
 * A discovery class that throws.
 */
final class ThrowingDiscovery implements DiscoversPermissions
{
    public function discover(): DiscoveryResult
    {
        throw new RuntimeException('discovery failed');
    }
}

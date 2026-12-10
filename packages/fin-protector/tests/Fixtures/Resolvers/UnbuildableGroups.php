<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\ResolvesGroups;
use FinityLabs\FinProtector\Data\Entity;
use RuntimeException;

/**
 * A resolver whose constructor throws.
 */
final class UnbuildableGroups implements ResolvesGroups
{
    public function __construct()
    {
        throw new RuntimeException('groups cannot be built');
    }

    public function group(Entity $entity): ?string
    {
        return null;
    }
}

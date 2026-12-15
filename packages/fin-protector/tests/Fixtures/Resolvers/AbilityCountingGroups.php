<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\ResolvesGroups;
use FinityLabs\FinProtector\Data\Entity;

/**
 * A host's group resolver that reads the abilities of the entry it is
 * handed, as a host that groups by what a class offers would.
 */
final class AbilityCountingGroups implements ResolvesGroups
{
    public function group(Entity $entity): ?string
    {
        return class_basename($entity->class).': '.implode(', ', $entity->abilities);
    }
}

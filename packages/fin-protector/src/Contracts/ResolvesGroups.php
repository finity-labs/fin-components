<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Contracts;

use FinityLabs\FinProtector\Data\Entity;

/**
 * Names the group an entry sits in, in the reader's language, or null for
 * none. Called with the entry's panel current.
 */
interface ResolvesGroups
{
    public function group(Entity $entity): ?string;
}

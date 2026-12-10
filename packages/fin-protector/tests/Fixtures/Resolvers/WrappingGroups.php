<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\ResolvesGroups;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Registry\GroupResolver;

/**
 * A host's group resolver that changes one package's group and passes the
 * rest on.
 */
final class WrappingGroups implements ResolvesGroups
{
    public function __construct(
        private readonly GroupResolver $default,
    ) {}

    public function group(Entity $entity): ?string
    {
        return $entity->package === 'audit' ? 'Audit trail' : $this->default->group($entity);
    }
}

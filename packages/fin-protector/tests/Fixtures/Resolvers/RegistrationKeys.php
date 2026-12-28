<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Registry\KeyBuilder;

/**
 * A host's key builder that puts how a class is registered in front of the
 * package's own key: plainly or not, under how many configurations, shown
 * by how many resources.
 */
final class RegistrationKeys implements BuildsPermissionKeys
{
    public function __construct(
        private readonly KeyBuilder $default,
    ) {}

    public function key(Entity $entity, string $ability): string
    {
        return implode('/', [
            $entity->registeredPlainly ? 'plain' : 'other',
            count($entity->configurationKeys),
            count($entity->resources),
            $this->default->key($entity, $ability),
        ]);
    }
}

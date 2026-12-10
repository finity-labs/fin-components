<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Data\Entity;
use RuntimeException;

/**
 * A host's key builder with a format of its own, which throws for one
 * ability and answers with nothing for another.
 */
final class ColonKeys implements BuildsPermissionKeys
{
    public function key(Entity $entity, string $ability): string
    {
        if ($ability === 'deleteAny') {
            throw new RuntimeException('no key for deleteAny');
        }

        if ($ability === 'delete') {
            return '';
        }

        return ucfirst($ability).':'.class_basename($entity->model ?? $entity->class);
    }
}

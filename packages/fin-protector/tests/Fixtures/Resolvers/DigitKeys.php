<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Data\Entity;

/**
 * A host's key builder that answers one ability with a number.
 */
final class DigitKeys implements BuildsPermissionKeys
{
    public function key(Entity $entity, string $ability): string
    {
        if ($ability === 'view') {
            return '42';
        }

        return class_basename($entity->model ?? $entity->class).'.'.$ability;
    }
}

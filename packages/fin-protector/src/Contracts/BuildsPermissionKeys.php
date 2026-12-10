<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Contracts;

use FinityLabs\FinProtector\Data\Entity;

/**
 * Builds the key of one ability of one entry. Never asked for an ability
 * the entry carries an exact key for.
 */
interface BuildsPermissionKeys
{
    public function key(Entity $entity, string $ability): string;
}

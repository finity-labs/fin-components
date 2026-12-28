<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Contracts;

use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Data\Entity;

/**
 * Names an entry, its abilities and a custom permission, in the reader's
 * language. The entry methods are called with the entry's panel current.
 */
interface ResolvesLabels
{
    public function label(Entity $entity): string;

    public function description(Entity $entity): ?string;

    public function abilityLabel(Entity $entity, string $ability): string;

    public function customLabel(CustomPermission $permission): string;

    /**
     * The word for one of Filament's twelve abilities, heading its column
     * in the editor. No entity: the same word for every row.
     */
    public function standardAbilityLabel(string $ability): string;
}

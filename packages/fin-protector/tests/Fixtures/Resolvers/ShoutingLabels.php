<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\ResolvesLabels;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Registry\LabelResolver;

/**
 * A host's label resolver that changes one answer and passes the rest on.
 * It shouts the word over each of Filament's columns too.
 */
final class ShoutingLabels implements ResolvesLabels
{
    public function __construct(
        private readonly LabelResolver $default,
    ) {}

    public function label(Entity $entity): string
    {
        return mb_strtoupper($this->default->label($entity));
    }

    public function description(Entity $entity): ?string
    {
        return $this->default->description($entity);
    }

    public function abilityLabel(Entity $entity, string $ability): string
    {
        return $this->default->abilityLabel($entity, $ability);
    }

    public function customLabel(CustomPermission $permission): string
    {
        return $this->default->customLabel($permission);
    }

    public function standardAbilityLabel(string $ability): string
    {
        return mb_strtoupper($this->default->standardAbilityLabel($ability));
    }
}

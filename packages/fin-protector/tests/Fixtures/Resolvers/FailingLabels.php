<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\ResolvesLabels;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Registry\LabelResolver;
use RuntimeException;

/**
 * A host's label resolver that throws for a text written as "fails", and
 * passes everything else on. A test picks the question by where it writes
 * that word. The word over a column throws for reorder, whatever the
 * config says, since a column's word written as "fails" would read the
 * same from the package.
 */
final class FailingLabels implements ResolvesLabels
{
    public function __construct(
        private readonly LabelResolver $default,
    ) {}

    public function label(Entity $entity): string
    {
        return $this->default->label($entity);
    }

    public function description(Entity $entity): ?string
    {
        if ($entity->description === 'fails') {
            throw new RuntimeException('description failed');
        }

        return $this->default->description($entity);
    }

    public function abilityLabel(Entity $entity, string $ability): string
    {
        if (($entity->abilityLabels[$ability] ?? null) === 'fails') {
            throw new RuntimeException('ability label failed');
        }

        return $this->default->abilityLabel($entity, $ability);
    }

    public function customLabel(CustomPermission $permission): string
    {
        if ($permission->label === 'fails') {
            throw new RuntimeException('custom label failed');
        }

        return $this->default->customLabel($permission);
    }

    public function standardAbilityLabel(string $ability): string
    {
        if ($ability === 'reorder') {
            throw new RuntimeException('standard ability label failed');
        }

        return $this->default->standardAbilityLabel($ability);
    }
}

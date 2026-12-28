<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\ResolvesLabels;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\LabelResolver;

/**
 * A host's label resolver that puts the German label behind the English one.
 * It reads the German one from the permissions, while the English are read.
 */
final class BilingualLabels implements ResolvesLabels
{
    public function __construct(
        private readonly LabelResolver $default,
    ) {}

    public function label(Entity $entity): string
    {
        $label = $this->default->label($entity);

        if (app()->getLocale() !== 'en') {
            return $label;
        }

        app()->setLocale('de');

        try {
            $same = array_filter(FinProtector::entities(), fn (EntityEntry $entry): bool => $entry->entity->class === $entity->class && $entry->entity->panel === $entity->panel);
        } finally {
            app()->setLocale('en');
        }

        return $label.' / '.array_values($same)[0]->label;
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
        return $this->default->standardAbilityLabel($ability);
    }
}

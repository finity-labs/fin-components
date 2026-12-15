<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Data;

use FinityLabs\FinProtector\Enums\EntityType;

/**
 * What one discovery run found.
 */
final class DiscoveryResult
{
    /**
     * @param  list<Entity>  $entities
     * @param  array<string, CustomPermission>  $customPermissions  by key
     * @param  list<Finding>  $findings
     */
    public function __construct(
        public readonly array $entities,
        public readonly array $customPermissions,
        public readonly array $findings,
    ) {}

    /**
     * A copy with the named lists replaced: with(entities: [...]).
     */
    public function with(mixed ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }

    /**
     * The one set of abilities a model has: the union of what each of its
     * resources ended up with, on every panel, in first-seen order. Each
     * resource's own entry still holds only what that resource offers.
     *
     * @param  class-string  $model
     *
     * @return list<string>
     */
    public function abilitiesOfModel(string $model): array
    {
        $abilities = [];

        foreach ($this->entities as $entity) {
            if ($entity->type === EntityType::Resource && $entity->model === $model) {
                $abilities = [...$abilities, ...array_filter($entity->abilities, is_string(...))];
            }
        }

        return array_values(array_unique($abilities));
    }
}

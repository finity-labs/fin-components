<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Data;

use FinityLabs\FinProtector\Enums\CollisionType;

/**
 * One permission claimed by more than one source. Every source stays in the
 * registry with its key.
 *
 * A key that is also the name of an ability says why it matters through its
 * type and its models. spatie answers a Gate ability with the permission of
 * the same name, so whoever holds this permission passes that ability's
 * policy check on every model that has the ability, whatever the policy
 * says. The models are the ones this registry knows. Both sides carry the
 * collision in their abilityNameCollisions: the row and the permission that
 * claim the key, and the row and the permission of each model listed. No
 * sentence is built here: whatever shows a collision words it from these
 * four fields.
 */
final class Collision
{
    /**
     * @param  list<string>  $keys  the key, or for keys that differ only by case every spelling
     * @param  list<string>  $sources  what claims it: a model or class name, "plugin:id" or "config"
     * @param  list<string>  $models  for a key that is an ability's name, the models that offer that ability. Empty for the other two kinds, and when no resource offers it
     */
    public function __construct(
        public readonly CollisionType $type,
        public readonly array $keys,
        public readonly array $sources,
        public readonly array $models = [],
    ) {}
}

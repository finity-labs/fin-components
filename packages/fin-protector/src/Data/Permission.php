<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Data;

use FinityLabs\FinProtector\Enums\PolicyState;

/**
 * One permission, unique by key: what a seeder creates and a check looks
 * up. Two resources on one model, and one class on two panels, offer the
 * same permission, so the places are lists.
 */
final class Permission
{
    /**
     * @param  string|null  $ability  null for a custom permission
     * @param  string  $label  the ability's label, or the custom permission's
     * @param  string|null  $entityLabel  the label of the first class that offers it, null for a custom permission
     * @param  class-string|null  $model  for a resource's ability
     * @param  list<string>  $panels
     * @param  list<string>  $sources  the classes that offer it, or "plugin:id" and "config" for a custom permission
     * @param  list<string>  $collidesWith  what else claims this permission, named as in Collision::$sources: for each class that offers it every claimant but its own model or class, and for a key a plugin or the config names every claimant, that source included. Empty when nothing else claims it
     * @param  list<string>  $accessOf  the panels this permission opens: it is their access permission
     * @param  list<Collision>  $abilityNameCollisions  the collisions over a key that is an ability's name which this permission is a side of: it is that key, or it is a model's own permission for that ability. Those are two permissions, so they are not in $collidesWith
     */
    public function __construct(
        public readonly string $key,
        public readonly ?string $ability,
        public readonly string $label,
        public readonly ?string $entityLabel = null,
        public readonly ?string $group = null,
        public readonly ?string $description = null,
        public readonly ?string $model = null,
        public readonly array $panels = [],
        public readonly array $sources = [],
        public readonly ?PolicyState $policyState = null,
        public readonly array $collidesWith = [],
        public readonly array $abilityNameCollisions = [],
        public readonly array $accessOf = [],
    ) {}
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Data;

/**
 * One class on one panel as the registry describes it: what discovery
 * found, plus its keys, its group and labels in the reader's language, for
 * a resource what its model's policy covers, and for a page or a widget what
 * its own check asks.
 */
final class EntityEntry
{
    /**
     * @param  array<string, string>  $keys  ability => key, for every ability the entity offers, in the entity's order
     * @param  array<string, string>  $abilityLabels  ability => label
     * @param  PolicyReport|null  $policy  resources only
     * @param  array<string, list<string>>  $collisions  ability => the other sources that claim its key, which makes them one permission
     * @param  array<string, list<Collision>>  $abilityNameCollisions  ability => the collisions over a key that is an ability's name which this row is a side of: its key is that name, or its model offers that ability under a key of its own. Those are two permissions, so they are not in $collisions
     * @param  array<string, array{reason: string, label: string, key: string|null}>  $refused  ability => why it has no key in $keys: the answer was empty, or made only of digits (the key is then kept here). It is no permission, and the editor draws it as a box nobody can tick
     * @param  AccessReport|null  $access  pages and widgets only: whether anything asks for the permission of its view box. Null where that could not be read, and in a registry that asks no policy
     */
    public function __construct(
        public readonly Entity $entity,
        public readonly string $label,
        public readonly ?string $group,
        public readonly ?string $description,
        public readonly array $keys,
        public readonly array $abilityLabels,
        public readonly ?PolicyReport $policy = null,
        public readonly array $collisions = [],
        public readonly array $abilityNameCollisions = [],
        public readonly array $refused = [],
        public readonly ?AccessReport $access = null,
    ) {}
}

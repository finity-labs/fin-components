<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Data;

use FinityLabs\FinProtector\Enums\EntityType;

/**
 * One class on one panel, with the abilities it ends up with after
 * convention, the class and the config. Build it with named arguments only,
 * so a property can be added at the end without touching a caller.
 *
 * group, label, description and key are carried as written. Nothing here
 * resolves or translates them.
 */
final class Entity
{
    /**
     * @param  class-string  $class
     * @param  list<string>  $abilities
     * @param  array<string, string>  $abilityLabels  for added abilities that were given a label
     * @param  class-string|null  $model  resources only, and null when the model class does not exist
     * @param  list<string>  $configurationKeys  the keys the class is registered under, in registration order
     * @param  bool  $registeredPlainly  false when the class is on the panel only as a configuration
     * @param  bool  $declaredOnClass  the class carries the attribute or a permission method
     * @param  bool  $namedInConfig  the host names the class under overrides
     */
    public function __construct(
        public readonly EntityType $type,
        public readonly string $class,
        public readonly string $panel,
        public readonly array $abilities,
        public readonly array $abilityLabels = [],
        public readonly ?string $model = null,
        public readonly bool $usesSoftDeletes = false,
        public readonly array $configurationKeys = [],
        public readonly bool $registeredPlainly = true,
        public readonly bool $declaredOnClass = false,
        public readonly bool $namedInConfig = false,
        public readonly ?string $group = null,
        public readonly ?string $label = null,
        public readonly ?string $description = null,
        public readonly ?string $key = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Data;

/**
 * What one layer says about one class: the class itself, or its entry under
 * overrides in the config. Null means the layer did not give the field, which
 * is not the same as giving an empty list.
 */
final class Declaration
{
    /**
     * @param  bool  $declared  whether the layer said anything at all, a bare attribute included
     * @param  array<string, ?string>|null  $add  ability => label, or null for no label
     * @param  list<string>|null  $only
     * @param  list<string>|null  $except
     * @param  array<string, string>|null  $keys  ability => exact key
     */
    public function __construct(
        public readonly bool $declared = false,
        public readonly ?array $add = null,
        public readonly ?array $only = null,
        public readonly ?array $except = null,
        public readonly ?string $group = null,
        public readonly ?string $label = null,
        public readonly ?string $description = null,
        public readonly ?string $key = null,
        public readonly ?array $keys = null,
    ) {}
}

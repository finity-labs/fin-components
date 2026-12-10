<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Attributes;

use Attribute;

/**
 * Declares the permissions of a resource, page or widget on the class itself.
 * The package reads the arguments by reflection and never builds this object,
 * so a class that carries it loads and runs where the package is not installed.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class Permissions
{
    /**
     * The order of these arguments is part of the contract: positional use
     * depends on it. A new argument can only be added at the end.
     *
     * @param  array<int|string, string>  $add  abilities to add, as 'ability' or 'ability' => 'Label'
     * @param  list<string>  $only  keep only these of the abilities the class has
     * @param  list<string>  $except  drop these
     * @param  array<string, string>  $keys  an exact key for single abilities, as 'ability' => 'key', stored as written
     */
    public function __construct(
        public array $add = [],
        public array $only = [],
        public array $except = [],
        public ?string $group = null,
        public ?string $label = null,
        public ?string $description = null,
        public ?string $key = null,
        public array $keys = [],
    ) {}
}

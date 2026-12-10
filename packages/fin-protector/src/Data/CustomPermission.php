<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Data;

/**
 * One permission that belongs to no resource, page or widget: declared by a
 * plugin, written in the host's config, or both. The key is stored exactly as
 * written.
 */
final class CustomPermission
{
    /**
     * @param  list<string>  $panels  every panel a plugin offers the key on, empty for a key from the config alone
     * @param  string|null  $plugin  the id of the plugin that declared it first, null for a key from the config alone
     */
    public function __construct(
        public readonly string $key,
        public readonly ?string $label = null,
        public readonly ?string $group = null,
        public readonly ?string $description = null,
        public readonly array $panels = [],
        public readonly ?string $plugin = null,
    ) {}
}

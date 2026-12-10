<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Data;

use FinityLabs\FinProtector\Enums\FindingType;

/**
 * One mistake found while reading. Collected, never thrown.
 */
final class Finding
{
    /**
     * @param  string  $subject  a class name, a plugin id or a config key
     * @param  array<string, mixed>  $details
     * @param  string|null  $panel  the panel being read, null for a mistake that belongs to no panel
     */
    public function __construct(
        public readonly FindingType $type,
        public readonly string $subject,
        public readonly array $details = [],
        public readonly ?string $panel = null,
    ) {}

    public function onPanel(?string $panel): self
    {
        return new self($this->type, $this->subject, $this->details, $panel);
    }
}

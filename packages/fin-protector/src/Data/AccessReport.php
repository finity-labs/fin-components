<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Data;

use FinityLabs\FinProtector\Enums\AccessState;

/**
 * What the registry could read about the check of one page or widget. Facts
 * only: what they mean to a reader is the wording of the screen and of
 * check.
 */
final class AccessReport
{
    /**
     * @param  bool  $usesTrait  the class or one of its parents has RequiresPermission
     * @param  string  $method  canAccess or canView, whichever Filament asks
     * @param  class-string  $class  the class that writes the method in force
     */
    public function __construct(
        public readonly AccessState $state,
        public readonly bool $usesTrait,
        public readonly string $method,
        public readonly string $class,
    ) {}

    /**
     * Whether the box in the editor decides nothing and nothing else decides
     * in its place.
     */
    public function isUnchecked(): bool
    {
        return $this->state === AccessState::Open || $this->state === AccessState::TraitReplaced;
    }
}

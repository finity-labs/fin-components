<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Data;

use FinityLabs\FinProtector\Enums\PolicyGap;
use FinityLabs\FinProtector\Enums\PolicyState;

/**
 * What the registry could read about the policy of one resource's model.
 * Facts only: what they mean to a reader is the screen's wording.
 */
final class PolicyReport
{
    /**
     * @param  class-string|null  $policy
     * @param  array<string, PolicyGap>  $gaps  by ability, for each offered ability that is not covered
     * @param  bool  $hasBefore  the policy has a before() method, which may answer ahead of any method read here
     */
    public function __construct(
        public readonly PolicyState $state,
        public readonly ?string $policy = null,
        public readonly array $gaps = [],
        public readonly bool $hasBefore = false,
    ) {}
}

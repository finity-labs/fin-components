<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\RegistrationState;

/**
 * One call that registers a generated policy for a model, in the provider
 * the generator writes, and how it stands there.
 */
final class Registration
{
    /**
     * @param  string  $model  the model's class, spelled as it is declared: the Gate matches the name as an exact string
     * @param  string  $policy  the policy's class
     * @param  string|null  $named  for a call that registers another policy: the class the provider names for the model
     * @param  string|null  $reason  for a blocked call: why it cannot be written
     */
    public function __construct(
        public readonly string $model,
        public readonly string $policy,
        public readonly RegistrationState $state,
        public readonly ?string $named = null,
        public readonly ?string $reason = null,
    ) {}

    /**
     * A copy of the line with the named fields changed.
     */
    public function with(mixed ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}

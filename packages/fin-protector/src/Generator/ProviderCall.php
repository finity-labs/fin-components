<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

/**
 * One Gate::policy() call of the provider the generator writes: the two
 * classes it names, whether the policy is there, and which class the Gate's
 * own map holds for the model now.
 *
 * A call can be one of two things that do no work: gone, where its policy
 * class does not exist, or outranked, where the Gate holds another class
 * for its model. It is never both. A call for whose model the Gate holds
 * nothing, because the provider is not loaded, is neither.
 */
final class ProviderCall
{
    /**
     * @param  string  $model  as the call writes it, without a leading backslash
     * @param  string  $policy  as the call writes it, without a leading backslash
     * @param  bool  $policyExists  whether the policy class is there; one whose file fails while it loads counts as there
     * @param  string|null  $held  the class the Gate's own map holds for the model, without a leading backslash; null where none
     * @param  string  $file  the provider's file, as a full path
     */
    public function __construct(
        public readonly string $model,
        public readonly string $policy,
        public readonly bool $policyExists,
        public readonly ?string $held,
        public readonly string $file,
    ) {}

    /**
     * Whether the policy class the call names does not exist.
     */
    public function gone(): bool
    {
        return ! $this->policyExists;
    }

    /**
     * Whether the policy is there and the Gate holds another class for the
     * model, so the call does nothing. Compared as PHP compares classes.
     */
    public function outranked(): bool
    {
        return $this->policyExists
            && $this->held !== null
            && strcasecmp(ltrim($this->held, '\\'), ltrim($this->policy, '\\')) !== 0;
    }
}

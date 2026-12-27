<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\MethodShape;
use FinityLabs\FinProtector\Enums\PolicyOwnership;

/**
 * What the planner knows about a model's policy, as values: the ones the
 * sentences of its plan are made from. It says what is there before the run,
 * so a forced run carries the facts an ordinary run carries.
 *
 * $policy and $policyFile are about the class Laravel gives for the model.
 * $editable, $missing, $notPublic, $notNaming and $hasBefore are about the
 * policy the plan is about. The two are one class, but for a plan that says
 * its policy is written and not in force: there the methods are those of the
 * written policy.
 */
final class PolicyFacts
{
    /**
     * @param  PolicyOwnership|null  $ownership  whose policy answers; null for the role model while a panel registers the shipped role policy, for a resource with no model, and where the policy could not be made or placed
     * @param  string|null  $policy  the class that answers for the model, its own or another's; null where none does
     * @param  string|null  $policyFile  that class's file, as a full path; where the policy could not be made because a file does not parse, that file, the policy's own or one it extends; null where none can be named
     * @param  bool  $editable  whether a run may add to the policy's file: a policy of the app, for this model, whose file was read
     * @param  array<string, list<string>>  $abilities  each declared ability with the keys its entries build: under its method's name, or under its own name where it can get no method
     * @param  list<string>  $missing  the declared methods the policy lacks
     * @param  list<string>  $notPublic  the declared methods that are there and that Laravel cannot call
     * @param  array<string, array{key: string, shape: MethodShape, checks: string|null}>  $notNaming  method name => the key it should name, what it does instead, and the key a single check asks for
     * @param  array<string, string>  $noMethod  ability => why it can get no method: no-key, several-keys or no-method-name
     * @param  bool  $hasBefore  whether the policy has a before() method, which may answer first
     * @param  bool  $staysOpen  no ability is declared and no policy answers
     * @param  list<string>  $movedFrom  the files that look like the model's policy from before a move, as full paths
     * @param  string|null  $namesake  the model whose policy Laravel gives for this one
     * @param  bool  $gone  Laravel has a policy class for the model and the class does not exist
     * @param  string|null  $notMade  Laravel has a policy for the model and could not make it: the message, on one line
     * @param  string|null  $notRead  a policy could not be read or planned: the plan's reason
     * @param  bool  $isRoleModel  the role model while a panel registers the shipped role policy
     */
    public function __construct(
        public readonly ?PolicyOwnership $ownership = null,
        public readonly ?string $policy = null,
        public readonly ?string $policyFile = null,
        public readonly bool $editable = false,
        public readonly array $abilities = [],
        public readonly array $missing = [],
        public readonly array $notPublic = [],
        public readonly array $notNaming = [],
        public readonly array $noMethod = [],
        public readonly bool $hasBefore = false,
        public readonly bool $staysOpen = false,
        public readonly array $movedFrom = [],
        public readonly ?string $namesake = null,
        public readonly bool $gone = false,
        public readonly ?string $notMade = null,
        public readonly ?string $notRead = null,
        public readonly bool $isRoleModel = false,
    ) {}

    /**
     * A copy of the facts with the named fields changed.
     */
    public function with(mixed ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}

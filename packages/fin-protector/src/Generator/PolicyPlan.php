<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\PlanAction;

/**
 * What a run of the generator does for one model, and why. A dry run prints
 * the plan and a real run applies it, so the two cannot differ.
 */
final class PolicyPlan
{
    /**
     * @param  class-string|string  $model  the model, or the resource's class where its model does not exist
     * @param  class-string|null  $policy  the class written to, or the class in force that the line is about
     * @param  string|null  $file  absolute; null where nothing is written
     * @param  array<string, string>  $add  method name => its text, in the order they are added
     * @param  array<string, string>  $replace  method name => its new text
     * @param  array<string, string>  $old  method name => the method as it stands
     * @param  list<string>  $notes  reports that change nothing
     * @param  list<string>  $warnings  said on a line of its own before the plan is applied
     * @param  list<string>  $asides  notes for a run that asks for more detail
     * @param  list<string>  $refused  what was due and is not written, each with its reason
     * @param  string|null  $source  the file's content the plan was made from; null for a new file
     * @param  string|null  $result  the content to write
     * @param  string|null  $package  the model's package by its full Composer name, from its target
     * @param  string|null  $gave  the class Laravel gave for the model when the plan was made; null where it gave none or could not be asked
     * @param  string|null  $notInForce  said of a policy that is written and that Laravel does not give for the model; a line prints it or not by what the run registers
     * @param  PolicyFacts|null  $facts  what the planner knows about the model's policy, as values; null only for a plan the planner did not make
     */
    public function __construct(
        public readonly string $model,
        public readonly PlanAction $action,
        public readonly ?string $policy = null,
        public readonly ?string $file = null,
        public readonly array $add = [],
        public readonly array $replace = [],
        public readonly array $old = [],
        public readonly array $notes = [],
        public readonly array $warnings = [],
        public readonly array $asides = [],
        public readonly array $refused = [],
        public readonly ?string $source = null,
        public readonly ?string $result = null,
        public readonly ?string $package = null,
        public readonly ?string $gave = null,
        public readonly ?string $notInForce = null,
        public readonly ?PolicyFacts $facts = null,
    ) {}

    /**
     * Whether applying the plan writes a file.
     */
    public function writes(): bool
    {
        return in_array($this->action, [PlanAction::Create, PlanAction::Add, PlanAction::Replace], true);
    }

    /**
     * A copy of the plan with the named fields changed.
     */
    public function with(mixed ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}

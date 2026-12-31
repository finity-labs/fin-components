<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;

/**
 * One thing the check found: what is wrong, where, and what settles it.
 */
final class CheckFinding
{
    /**
     * @param  string  $subject  what an entry of the accept list names, exactly: a key, a model, a class or a config key
     * @param  string  $text  what is wrong, on one line, without the way out
     * @param  string  $wayOut  the command or the setting that settles it; empty for a note that needs none
     * @param  string|null  $file  the file it is about, from the project's root
     * @param  string|null  $guard  the guard, for a finding about a row
     * @param  string|null  $model  the model it is about. Never printed
     * @param  string|null  $method  the policy's method it is about
     * @param  int|null  $roles  how many roles hold the row
     * @param  int|null  $count  how many users the finding counted: the ones a panel's permission would refuse
     */
    public function __construct(
        public readonly CheckType $type,
        public readonly string $subject,
        public readonly string $text,
        public readonly string $wayOut = '',
        public readonly ?string $file = null,
        public readonly ?string $guard = null,
        public readonly ?string $model = null,
        public readonly ?string $method = null,
        public readonly ?int $roles = null,
        public readonly bool $accepted = false,
        public readonly ?int $count = null,
    ) {}

    public function level(): CheckLevel
    {
        return $this->type->level();
    }

    /**
     * A copy of the finding with the named fields changed.
     */
    public function with(mixed ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}

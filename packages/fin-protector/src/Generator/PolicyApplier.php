<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Files\FileWriter;
use ReflectionClass;

/**
 * Applies one plan: writes its result through the safe write path, or hands
 * the plan back as skipped with the reason nothing was written.
 *
 * A plan is made from what was on disk when the planner read it. Before the
 * write the ground is looked at once more: the file must still hold what
 * the plan was made from, a new file's place must still be empty, and a
 * class PHP has loaded must come from the file that is about to change.
 * Nothing is thrown from here: the writer answers in words too.
 */
final class PolicyApplier
{
    private const NOT_WRITTEN = 'not written: %s';

    private const CHANGED = '%s changed since the plan was made';

    private const APPEARED = '%s appeared since the plan was made';

    private const LOADED_ELSEWHERE = 'the loaded class %s comes from another file';

    private const NO_FILE = 'the plan names no file';

    private const NO_TEXT = 'the plan holds no text';

    public function __construct(
        private readonly FileWriter $writer,
        private readonly HostLayout $layout,
    ) {}

    /**
     * The plan as it went. A plan that writes nothing comes back as it is,
     * and so does a plan whose file is in place. A plan that could not be
     * written comes back as skipped: its first refusal is "not written:"
     * with the reason, its result is gone, and its file and its methods
     * stay, so a line can still name what was due.
     */
    public function apply(PolicyPlan $plan): PolicyPlan
    {
        if (! $plan->writes()) {
            return $plan;
        }

        $reason = $this->whyNot($plan) ?? $this->writer->write((string) $plan->file, (string) $plan->result);

        if ($reason === null) {
            return $plan;
        }

        return $plan->with(
            action: PlanAction::Skip,
            result: null,
            refused: [sprintf(self::NOT_WRITTEN, $reason), ...$plan->refused],
        );
    }

    /**
     * What stands against the write before the writer is asked, or null.
     * A path in a reason is from the project root.
     */
    private function whyNot(PolicyPlan $plan): ?string
    {
        $file = $plan->file;

        if ($file === null) {
            return self::NO_FILE;
        }

        if ($plan->result === null) {
            return self::NO_TEXT;
        }

        clearstatcache(true, $file);

        if ($plan->source !== null) {
            // The plan edits a file: it must be there, and hold exactly what the plan was made from. A file that can no longer be read holds something else as far as anyone can tell.
            if (! is_file($file) || @file_get_contents($file) !== $plan->source) {
                return sprintf(self::CHANGED, $this->layout->relative($file));
            }
        } elseif (file_exists($file) || is_link($file)) {
            return sprintf(self::APPEARED, $this->layout->relative($file));
        }

        $policy = $plan->policy;

        if ($policy !== null && class_exists($policy, false)) {
            // A class PHP runs from another file: an edit here would change a file that is not the one in use.
            $loadedFrom = (new ReflectionClass($policy))->getFileName();

            if (! is_string($loadedFrom) || $this->layout->real($loadedFrom) !== $this->layout->real($file)) {
                return sprintf(self::LOADED_ELSEWHERE, $policy);
            }
        }

        return null;
    }
}

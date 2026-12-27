<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\RegistrationState;
use FinityLabs\FinProtector\Files\FileWriter;

/**
 * Applies a registration plan: writes the provider, then the provider's
 * entry in the app's list, each through the safe write path, and hands the
 * plan back as it went.
 *
 * The provider comes first. The entry is written only once the provider is
 * in place, because a list that names a class with no file stops the app,
 * and a provider that nothing lists harms nothing.
 *
 * A plan is made from what was on disk when the planner read it. Before
 * each write the ground is looked at once more: a file the plan edits must
 * still hold what the plan was made from, and a new file's place must still
 * be empty. Nothing is thrown from here: the writer answers in words too.
 *
 * It writes those two files and no third, and deletes nothing.
 */
final class RegistrationApplier
{
    private const CHANGED = '%s changed since the plan was made';

    private const APPEARED = '%s appeared since the plan was made';

    public function __construct(
        private readonly FileWriter $writer,
        private readonly HostLayout $layout,
    ) {}

    /**
     * The plan as it went. A call that was written stays due, and its
     * provider's content stays on the plan; an entry that was written stays
     * due, and the list's content stays on the plan.
     *
     * Where the provider could not be written, every due call comes back
     * blocked with the reason and the provider's content is gone. Where the
     * entry could not be written, it comes back blocked with the reason and
     * the list's content is gone; the provider stays as written. An entry
     * that no call needs any longer comes back as none.
     */
    public function apply(RegistrationPlan $plan): RegistrationPlan
    {
        return $this->entry($this->provider($plan));
    }

    /**
     * The provider's step: the plan's content goes to the provider's file.
     */
    private function provider(RegistrationPlan $plan): RegistrationPlan
    {
        if ($plan->providerResult === null || $plan->providerFile === null) {
            return $plan;
        }

        $reason = $this->whyNot($plan->providerFile, $plan->providerSource)
            ?? $this->writer->write($plan->providerFile, $plan->providerResult);

        if ($reason === null) {
            return $plan->with(providerExists: true);
        }

        return $plan->with(
            registrations: array_map(
                static fn (Registration $line): Registration => $line->state === RegistrationState::Due
                    ? $line->with(state: RegistrationState::Blocked, reason: $reason)
                    : $line,
                $plan->registrations,
            ),
            providerResult: null,
        );
    }

    /**
     * The entry's step, taken only where the entry is due, the provider's
     * file is in place, and a call in it is the run's own: written now, or
     * there before.
     */
    private function entry(RegistrationPlan $plan): RegistrationPlan
    {
        if ($plan->entry !== RegistrationState::Due || $plan->listResult === null || $plan->listFile === null) {
            return $plan;
        }

        $wanted = array_filter(
            $plan->registrations,
            static fn (Registration $line): bool => in_array($line->state, [RegistrationState::Due, RegistrationState::There], true),
        );

        if ($wanted === [] || ! $plan->providerExists) {
            return $plan->with(entry: null, listResult: null);
        }

        $reason = $this->whyNot($plan->listFile, $plan->listSource)
            ?? $this->writer->write($plan->listFile, $plan->listResult);

        if ($reason === null) {
            return $plan;
        }

        return $plan->with(entry: RegistrationState::Blocked, entryReason: $reason, listResult: null);
    }

    /**
     * What stands against a write before the writer is asked, or null. The
     * file is named from the project root.
     *
     * @param  string|null  $source  the content the plan was made from; null for a new file
     */
    private function whyNot(string $file, ?string $source): ?string
    {
        clearstatcache(true, $file);

        if ($source !== null) {
            // The plan edits a file: it must be there, and hold exactly what the plan was made from. A file that can no longer be read holds something else as far as anyone can tell.
            if (! is_file($file) || @file_get_contents($file) !== $source) {
                return sprintf(self::CHANGED, $this->layout->relative($file));
            }

            return null;
        }

        if (file_exists($file) || is_link($file)) {
            return sprintf(self::APPEARED, $this->layout->relative($file));
        }

        return null;
    }
}

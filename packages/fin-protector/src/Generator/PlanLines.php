<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\PlanAction;

/**
 * A plan as the line a run prints for it, and the plans of a run as its
 * closing count. Plain text in English: nothing is written here, and no
 * console is asked, so every sentence can be read as a string.
 *
 * A line has two columns. The left one is the first word and what the line
 * is about: the file from the project root, or the model where the line is
 * about no file of the app. The right one is the detail, then what was
 * refused, then the notes, joined by a semicolon. No part ends with a full
 * stop: the console's two-column line drops one without a word.
 */
final class PlanLines
{
    public const RUN = 'run';

    public const DRY_RUN = 'dry-run';

    public const PRODUCTION = 'production';

    /**
     * The first word of a plan that writes, by its action and the kind of
     * run.
     */
    private const WORDS = [
        self::RUN => ['create' => 'Created', 'add' => 'Added', 'replace' => 'Replaced'],
        self::DRY_RUN => ['create' => 'Would create', 'add' => 'Would add', 'replace' => 'Would replace'],
        self::PRODUCTION => ['create' => 'Missing', 'add' => 'Missing', 'replace' => 'Missing'],
    ];

    private const KEPT = 'Kept';

    private const SKIPPED = 'Skipped';

    private const LOOKS_MOVED = 'Looks moved';

    private const NOTHING_TO_ADD = 'nothing to add';

    private const ADDED_TOO = 'added %s';

    private const NOT_CREATED = 'not created in production: %s';

    private const NOT_ADDED = 'not added in production: %s';

    private const NOT_REPLACED = 'not replaced in production: %s';

    private const AS_IT_STANDS = '%s, as it stands:';

    private const COUNTS = [
        self::RUN => '%d created, %d added to, %d replaced, %d kept, %d skipped.',
        self::DRY_RUN => '%d to create, %d to add to, %d to replace in, %d kept, %d skipped.',
    ];

    private const COUNT_IN_PRODUCTION = '%d missing, %d kept, %d skipped.';

    private const TO_LOOK_AT = ' %d to look at.';

    /**
     * What stands before every line of a method as it stands.
     */
    private const INDENT = '    ';

    public function __construct(private readonly HostLayout $layout) {}

    /**
     * One plan as its line. In a real run the plan is the one the applier
     * handed back, so a plan that could not be written reads as skipped.
     *
     * @return array{left: string, right: string, quiet: bool} quiet: the line is shown only to a run that asks for more
     */
    public function line(PolicyPlan $plan, string $mode = self::RUN, bool $verbose = false): array
    {
        $said = [...$plan->refused, ...$plan->notes];

        $right = [
            ...$this->detail($plan, $mode, $said === []),
            ...$said,
            ...($verbose ? $plan->asides : []),
        ];

        return [
            'left' => $this->firstWord($plan, $mode).' '.$this->subject($plan),
            'right' => implode('; ', $right),
            'quiet' => $plan->action === PlanAction::Keep && $said === [],
        ];
    }

    /**
     * The line that goes before a plan's own line, or null: a model that
     * looks moved, named with the policy file it left behind. The same in
     * every kind of run.
     *
     * @return array{left: string, right: string}|null
     */
    public function warning(PolicyPlan $plan): ?array
    {
        if ($plan->warnings === []) {
            return null;
        }

        return [
            'left' => self::LOOKS_MOVED.' '.$plan->model,
            'right' => implode('; ', $plan->warnings),
        ];
    }

    /**
     * The closing count: every plan once, by its line's first word, so the
     * numbers add up to the number of plans. Then how many models are to
     * look at: each one whose line holds a note or a refusal, each one with
     * a line above its own, and each one the check after the write named.
     *
     * @param  list<PolicyPlan>  $plans
     * @param  list<string>  $alsoToLookAt  models with a line of the check after the write
     */
    public function count(array $plans, string $mode = self::RUN, array $alsoToLookAt = []): string
    {
        $named = array_map(self::named(...), $alsoToLookAt);
        $by = ['create' => 0, 'add' => 0, 'replace' => 0, 'keep' => 0, 'skip' => 0];
        $toLookAt = 0;

        foreach ($plans as $plan) {
            $by[$plan->action->value]++;

            if ($plan->notes !== [] || $plan->refused !== [] || $plan->warnings !== [] || in_array(self::named($plan->model), $named, true)) {
                $toLookAt++;
            }
        }

        $counted = $mode === self::PRODUCTION
            ? sprintf(self::COUNT_IN_PRODUCTION, $by['create'] + $by['add'] + $by['replace'], $by['keep'], $by['skip'])
            : sprintf(self::COUNTS[$mode] ?? self::COUNTS[self::RUN], $by['create'], $by['add'], $by['replace'], $by['keep'], $by['skip']);

        return count($plans).' '.(count($plans) === 1 ? 'model' : 'models').': '.$counted
            .($toLookAt === 0 ? '' : sprintf(self::TO_LOOK_AT, $toLookAt));
    }

    /**
     * For a forced dry run: each method the plan would replace, as it
     * stands in the file. Under a line with its name come the file's own
     * lines, each four blanks in. The planner holds a method from its first
     * word on, so the blanks the file has before that word are put back.
     *
     * @return list<string>
     */
    public function standing(PolicyPlan $plan): array
    {
        $lines = [];

        foreach (array_keys($plan->replace) as $name) {
            $method = $plan->old[$name] ?? null;

            if ($method === null) {
                continue;
            }

            $lines[] = sprintf(self::AS_IT_STANDS, $name);

            foreach (preg_split('/\R/', self::leadOf($method, $plan->source).$method) ?: [] as $line) {
                $lines[] = self::INDENT.$line;
            }
        }

        return $lines;
    }

    private function firstWord(PolicyPlan $plan, string $mode): string
    {
        return match ($plan->action) {
            PlanAction::Keep => self::KEPT,
            PlanAction::Skip => self::SKIPPED,
            default => (self::WORDS[$mode] ?? self::WORDS[self::RUN])[$plan->action->value],
        };
    }

    /**
     * What the line is about: the file from the project root, or the model.
     * A skipped plan is about its model also where it names a file: nothing
     * was written there.
     */
    private function subject(PolicyPlan $plan): string
    {
        return $plan->action === PlanAction::Skip || $plan->file === null
            ? $plan->model
            : $this->layout->relative($plan->file);
    }

    /**
     * What the run did, or would do, in the words of the kind of run. A
     * kept policy says that nothing is to add only where it has nothing
     * else to say; a skipped one has no detail but its reasons.
     *
     * @return list<string>
     */
    private function detail(PolicyPlan $plan, string $mode, bool $nothingSaid): array
    {
        $inProduction = $mode === self::PRODUCTION;
        $added = implode(', ', array_keys($plan->add));
        $replaced = implode(', ', array_keys($plan->replace));

        return match ($plan->action) {
            PlanAction::Create => [self::worded($inProduction ? self::NOT_CREATED : null, self::methods(count($plan->add)))],
            PlanAction::Add => [self::worded($inProduction ? self::NOT_ADDED : null, $added)],
            PlanAction::Replace => [
                self::worded($inProduction ? self::NOT_REPLACED : null, $replaced),
                ...($plan->add === [] ? [] : [self::worded($inProduction ? self::NOT_ADDED : self::ADDED_TOO, $added)]),
            ],
            PlanAction::Keep => $nothingSaid ? [self::NOTHING_TO_ADD] : [],
            PlanAction::Skip => [],
        };
    }

    private static function worded(?string $sentence, string $what): string
    {
        return $sentence === null ? $what : sprintf($sentence, $what);
    }

    private static function methods(int $count): string
    {
        return $count.' '.($count === 1 ? 'method' : 'methods');
    }

    /**
     * The blanks the file has between the start of the method's line and
     * the method, or nothing where the method does not start its line or
     * the file's text is not at hand.
     */
    private static function leadOf(string $method, ?string $source): string
    {
        $at = $source === null || $method === '' ? false : strpos($source, $method);

        if ($at === false) {
            return '';
        }

        $before = substr((string) $source, 0, $at);
        $lead = (string) preg_replace('/^.*\R/s', '', $before);

        return trim($lead) === '' ? $lead : '';
    }

    /**
     * A class name as it is compared: in lower case, with no leading
     * backslash.
     */
    private static function named(string $class): string
    {
        return strtolower(ltrim($class, '\\'));
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\RegistrationState;
use FinityLabs\FinProtector\Enums\RowsState;

/**
 * A plan as the line a run prints for it, and the plans of a run as its
 * closing count: a model's policy plan, the registration plan, and a
 * guard's row plan. Plain text in English: nothing is written here, and no
 * console is asked, so every sentence can be read as a string.
 *
 * A line has two columns. The left one is the first word and what the line
 * is about: the file from the project root, or the model where the line is
 * about no file of the app. The right one is the detail, then what was
 * refused, then the notes, joined by a semicolon. No part ends with a full
 * stop: the console's two-column line drops one without a word.
 *
 * A policy that is written and that Laravel does not give for its model
 * has a sentence of its own on the plan. Whether a line prints it, and how
 * it ends, is settled here from what the run registers: a run that brings
 * the policy into force does not also say that it is not in force.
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
     * What ends the sentence about a package's model whose written policy
     * is not in force, where the run plans no call for it: registering is
     * left to the host.
     */
    private const REGISTER_IT = ': register it with Gate::policy()';

    private const NAMES_ANOTHER = '%s names %s for this model';

    private const REGISTERED = 'Registered';

    private const WOULD_REGISTER = 'Would register';

    private const NOT_REGISTERED = 'Not registered';

    private const LISTED = 'Listed';

    private const WOULD_LIST = 'Would list';

    private const NOT_LISTED = 'Not listed';

    private const MISSING = 'Missing';

    private const REGISTERED_IN = '%s in %s';

    private const NOT_REGISTERED_IN_PRODUCTION = 'not registered in production: %s';

    private const NOT_LISTED_IN_PRODUCTION = 'not listed in production';

    private const CALL_TO_ADD = '%s: add Gate::policy(\\%s::class, \\%s::class); to a provider\'s boot()';

    private const ENTRY_TO_ADD = '%s: add %s::class to %s';

    private const ENTRY_FOR_THE_CONFIG = '%s: add %s::class to the providers list in config/app.php';

    /**
     * The app's provider list as a line names it where the plan holds no
     * path for it.
     */
    private const PROVIDER_LIST = 'bootstrap/providers.php';

    /**
     * What stands before every line of a method as it stands.
     */
    private const INDENT = '    ';

    private const ROWS = 'Rows';

    private const ROW = 'Row';

    private const TWIN = 'Twin';

    private const REFUSED = 'Refused';

    private const ROWS_CREATED = '%d created';

    private const ROWS_WOULD_BE_CREATED = '%d would be created';

    private const ROWS_IN_ANOTHER_SPELLING = '%d stored in another spelling';

    private const ROWS_REFUSED = '%d refused';

    private const NOTHING_TO_CREATE = 'nothing to create';

    private const ROWS_SKIPPED = 'skipped: %s';

    private const ROWS_NOT_LOOKED_AT = 'not looked at: %s';

    private const ROWS_NOT_CREATED = 'not created: %s';

    private const TABLES_MISSING = 'the permission tables are missing';

    private const ROW_CREATED = 'created on %s';

    private const ROW_WOULD_BE_CREATED = 'would be created on %s';

    private const TWIN_STORED = 'stored as %s on %s: a check for %s finds no row';

    private const NO_ROW = 'no row on %s: %s';

    /**
     * Why a key gets no row, by the reason the editor draws its box
     * disabled for. The detail goes where the sentence has a place for it:
     * the limit, the other spelling.
     */
    private const REASONS = [
        'empty' => 'the key is empty',
        'digits' => 'the key is made of digits only',
        'character' => 'the key holds *, a comma or |',
        'length' => 'the key is longer than %s characters',
        'case' => 'it differs from %s only by case',
    ];

    private const NO_ROWS_TO_CREATE = 'No rows to create.';

    /**
     * The count a row run closes on, for one row and for any other number.
     */
    private const ROWS_COUNTED = [
        self::RUN => ['%d row created.', '%d rows created.'],
        self::DRY_RUN => ['%d row to create.', '%d rows to create.'],
    ];

    /**
     * Said before a run's count, for one row and for any other number. The
     * check's own list names the rows.
     */
    private const UNDECLARED = [
        '%d row that nothing declares: php artisan fin-protector:check -v lists them.',
        '%d rows that nothing declares: php artisan fin-protector:check -v lists them.',
    ];

    public function __construct(private readonly HostLayout $layout) {}

    /**
     * One plan as its line. In a real run the plan is the one the applier
     * handed back, so a plan that could not be written reads as skipped.
     *
     * With the run's registration plan the line says of a written policy
     * that is not in force what that plan leaves to say, and names what the
     * model waits for where no line of the registration does. With none it
     * says the sentence with the ending it had before a run registered
     * anything. Either way it stands after what was refused and before the
     * plan's other notes.
     *
     * For a run that asks for more the line ends with the plan's asides,
     * then with what the registration plan notes about the model: that the
     * host's policy guess could not be read, or could not be asked about
     * it. A run that does not ask gets neither.
     *
     * @return array{left: string, right: string, quiet: bool} quiet: the line is shown only to a run that asks for more
     */
    public function line(PolicyPlan $plan, string $mode = self::RUN, bool $verbose = false, ?RegistrationPlan $registration = null): array
    {
        $said = [...$plan->refused, ...$this->report($plan, $mode, $registration), ...$plan->notes];

        $right = [
            ...$this->detail($plan, $mode, $said === []),
            ...$said,
            ...($verbose ? [...$plan->asides, ...($registration?->asidesOf($plan->model) ?? [])] : []),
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
     * The lines of the registration, in the order the work is done: one
     * per call that is written or cannot be, in the plan's order, then the
     * entry. A call or an entry that is there has no line, and neither has
     * a call that names another class: the model's own line says that.
     *
     * A call that is due reads as registered, as one a run would register,
     * or in production as missing, and carries what its model waits for. A
     * call or an entry that cannot be written reads the same in every kind
     * of run: the reason, then what to add by hand.
     *
     * @return list<array{left: string, right: string, quiet: bool}> quiet is off for each: every line is always shown
     */
    public function registration(RegistrationPlan $plan, string $mode = self::RUN): array
    {
        $provider = $this->providerName($plan);
        $lines = [];

        foreach ($plan->registrations as $line) {
            if ($line->state === RegistrationState::Blocked) {
                $lines[] = [
                    'left' => self::NOT_REGISTERED.' '.$line->model,
                    'right' => sprintf(self::CALL_TO_ADD, (string) $line->reason, ltrim($line->model, '\\'), ltrim($line->policy, '\\')),
                    'quiet' => false,
                ];

                continue;
            }

            if ($line->state !== RegistrationState::Due) {
                continue;
            }

            if ($mode === self::PRODUCTION) {
                $lines[] = ['left' => self::MISSING.' '.$provider, 'right' => sprintf(self::NOT_REGISTERED_IN_PRODUCTION, $line->model), 'quiet' => false];

                continue;
            }

            $lines[] = [
                'left' => ($mode === self::DRY_RUN ? self::WOULD_REGISTER : self::REGISTERED).' '.$line->model,
                'right' => implode('; ', [sprintf(self::REGISTERED_IN, $line->policy, $provider), ...self::waits($plan, $line->model)]),
                'quiet' => false,
            ];
        }

        $list = $plan->listFile === null ? self::PROVIDER_LIST : $this->layout->relative($plan->listFile);
        $entry = ltrim((string) $plan->providerClass, '\\');

        if ($plan->entry === RegistrationState::Due) {
            $lines[] = $mode === self::PRODUCTION
                ? ['left' => self::MISSING.' '.$provider, 'right' => self::NOT_LISTED_IN_PRODUCTION, 'quiet' => false]
                : ['left' => ($mode === self::DRY_RUN ? self::WOULD_LIST : self::LISTED).' '.$provider, 'right' => $list, 'quiet' => false];
        }

        if ($plan->entry === RegistrationState::Blocked) {
            $lines[] = [
                'left' => self::NOT_LISTED.' '.$provider,
                'right' => $plan->noList()
                    ? sprintf(self::ENTRY_FOR_THE_CONFIG, RegistrationPlan::NO_LIST, $entry)
                    : sprintf(self::ENTRY_TO_ADD, (string) $plan->entryReason, $entry, $list),
                'quiet' => false,
            ];
        }

        return $lines;
    }

    /**
     * What ends the line the check after the write prints for a policy
     * that is not in force, with its colon, or nothing.
     *
     * For a model the run holds a call for, the commands of what the model
     * waits for: the run has registered the policy, or has said what to
     * add. For a model it holds none for, the ending from before a run
     * registered anything: that registering is left to the host for a
     * package's model, and for an app model the command that builds the
     * class map again where a class loader answers from its map alone.
     */
    public function afterNotInForce(PolicyPlan $plan, RegistrationPlan $registration, bool $classMapIsAuthoritative): string
    {
        if ($registration->of($plan->model) === null) {
            if ($plan->package !== null) {
                return self::REGISTER_IT;
            }

            return $classMapIsAuthoritative ? ': '.self::command(RegistrationPlan::WAITS_FOR_CLASS_MAP) : '';
        }

        $commands = array_map(self::command(...), self::waits($registration, $plan->model));

        return $commands === [] ? '' : ': '.implode('; ', $commands);
    }

    /**
     * The closing count: every plan once, by its line's first word, so the
     * numbers add up to the number of plans. Then how much is to look at:
     * each model whose line holds a note or a refusal, each one with a line
     * above its own, and each one the check after the write named; and of
     * the run's rows each key whose row is stored in another spelling and
     * each key that gets no row, on each guard.
     *
     * With the run's registration plan a model also counts where its line
     * says that its policy is not in force or that the provider names
     * another class, where it waits, and where its call cannot be written;
     * and an entry that cannot be written counts one. A model counts once,
     * whatever names it.
     *
     * The note about the console alone does not count a model whose policy
     * the run brings into force: the run settled what the note warns of. It
     * stays on the model's line. In production nothing is registered, so
     * there it counts.
     *
     * @param  list<PolicyPlan>  $plans
     * @param  list<string>  $alsoToLookAt  models with a line of the check after the write
     * @param  list<RowPlan>  $rows  the row plans of the same run
     */
    public function count(array $plans, string $mode = self::RUN, array $alsoToLookAt = [], array $rows = [], ?RegistrationPlan $registration = null): string
    {
        $named = array_map(self::named(...), $alsoToLookAt);
        $by = ['create' => 0, 'add' => 0, 'replace' => 0, 'keep' => 0, 'skip' => 0];
        $toLookAt = 0;

        foreach ($plans as $plan) {
            $by[$plan->action->value]++;

            $settled = $mode !== self::PRODUCTION && ($registration?->bringsIntoForce($plan->model) ?? false);
            $notes = $settled
                ? array_filter($plan->notes, static fn (string $note): bool => ! PolicyPlanner::isAboutTheConsole($note))
                : $plan->notes;

            if ($notes !== []
                || $plan->refused !== []
                || $plan->warnings !== []
                || in_array(self::named($plan->model), $named, true)
                || $this->report($plan, $mode, $registration) !== []
                || ($registration !== null && self::isHeldUp($registration, $plan->model))
            ) {
                $toLookAt++;
            }
        }

        if ($registration?->entry === RegistrationState::Blocked) {
            $toLookAt++;
        }

        $toLookAt += $this->rowsToLookAt($rows);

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

    /**
     * One guard's rows as the lines a run prints for them, in this order:
     * the guard's own line with the count, a line for each created key,
     * a line for each key whose row is stored in another spelling, and a
     * line for each key that gets no row. A dry run says what would be
     * created; every other kind of run says what was, production included:
     * rows are created there.
     *
     * The guard's line is shown only to a run that asks for more where
     * nothing is due and no key is to name, and so is every created key's
     * line. A key stored in another spelling and a refused key are named in
     * every kind of run. Where the rows could not be looked at, or the
     * write was not made, the guard's line says why.
     *
     * @return list<array{left: string, right: string, quiet: bool}> quiet: the line is shown only to a run that asks for more
     */
    public function rows(RowPlan $plan, string $mode = self::RUN): array
    {
        $dry = $mode === self::DRY_RUN;
        $subject = self::ROWS.' '.$plan->guard;
        $why = $this->whyNoRows($plan);

        if ($why !== null) {
            return [['left' => $subject, 'right' => sprintf($dry ? self::ROWS_NOT_LOOKED_AT : self::ROWS_SKIPPED, $why), 'quiet' => false]];
        }

        $made = $plan->failed !== null ? [] : ($dry ? $plan->due : $plan->created ?? []);
        $nothing = $plan->failed === null && $plan->due === [] && $plan->twins === [] && $plan->refused === [];

        $counted = [
            sprintf($dry ? self::ROWS_WOULD_BE_CREATED : self::ROWS_CREATED, count($made)),
            ...($plan->twins === [] ? [] : [sprintf(self::ROWS_IN_ANOTHER_SPELLING, count($plan->twins))]),
            ...($plan->refused === [] ? [] : [sprintf(self::ROWS_REFUSED, count($plan->refused))]),
        ];

        $lines = [[
            'left' => $subject,
            'right' => match (true) {
                $plan->failed !== null => sprintf(self::ROWS_NOT_CREATED, rtrim($plan->failed, '.')),
                $nothing => self::NOTHING_TO_CREATE,
                default => implode(', ', $counted),
            },
            'quiet' => $nothing,
        ]];

        foreach ($made as $key) {
            $lines[] = ['left' => self::ROW.' '.$key, 'right' => sprintf($dry ? self::ROW_WOULD_BE_CREATED : self::ROW_CREATED, $plan->guard), 'quiet' => true];
        }

        foreach ($plan->twins as $key => $stored) {
            $lines[] = ['left' => self::TWIN.' '.$key, 'right' => sprintf(self::TWIN_STORED, $stored, $plan->guard, $key), 'quiet' => false];
        }

        foreach ($plan->refused as $key => [$reason, $detail]) {
            // PHP keeps a key made only of digits as a number. An ability whose key came out empty has no name to print.
            $lines[] = [
                'left' => (string) $key === '' ? self::REFUSED : self::REFUSED.' '.$key,
                'right' => sprintf(self::NO_ROW, $plan->guard, isset(self::REASONS[$reason]) ? sprintf(self::REASONS[$reason], (string) $detail) : $reason),
                'quiet' => false,
            ];
        }

        return $lines;
    }

    /**
     * Why a guard's rows could not be looked at, without a full stop, or
     * null where they could: the permission tables are missing, or the
     * database did not answer and said this.
     */
    public function whyNoRows(RowPlan $plan): ?string
    {
        return match ($plan->state) {
            RowsState::Ready => null,
            RowsState::NoTables => self::TABLES_MISSING,
            RowsState::NoDatabase => rtrim((string) $plan->reason, '.'),
        };
    }

    /**
     * How many row lines are to look at: each key whose row is stored in
     * another spelling and each key that gets no row, on each guard.
     *
     * @param  list<RowPlan>  $plans
     */
    public function rowsToLookAt(array $plans): int
    {
        return array_sum(array_map(static fn (RowPlan $plan): int => count($plan->twins) + count($plan->refused), $plans));
    }

    /**
     * The sentence a row run closes on: how many rows were created, or
     * after a dry run how many are to create, or that there are none to
     * create. Then how many lines are to look at. Rows that were due and
     * were not made count as none created.
     *
     * @param  list<RowPlan>  $plans
     */
    public function rowCount(array $plans, string $mode = self::RUN): string
    {
        $dry = $mode === self::DRY_RUN;
        $due = 0;
        $made = 0;

        foreach ($plans as $plan) {
            $due += count($plan->due);
            $made += count($dry ? $plan->due : $plan->created ?? []);
        }

        $counted = $due === 0
            ? self::NO_ROWS_TO_CREATE
            : sprintf(self::ROWS_COUNTED[$dry ? self::DRY_RUN : self::RUN][$made === 1 ? 0 : 1], $made);

        $toLookAt = $this->rowsToLookAt($plans);

        return $counted.($toLookAt === 0 ? '' : sprintf(self::TO_LOOK_AT, $toLookAt));
    }

    /**
     * The sentence about the rows nothing declares, on every guard of the
     * app together, or null where there is none. It is no line to look at:
     * a row may be a host's own.
     */
    public function undeclared(int $rows): ?string
    {
        return $rows === 0 ? null : sprintf(self::UNDECLARED[$rows === 1 ? 0 : 1], $rows);
    }

    /**
     * What a model's own line reports beside its plan's notes: that its
     * written policy is not in force, that the provider names another class
     * for it, and what it waits for.
     *
     * With no registration plan: the sentence, with the hint for a
     * package's model. With one, by what it says of the model. No call is
     * planned: the sentence with that same ending. The run brings the
     * policy into force: nothing. The provider names another class: the
     * sentence, then the provider's, which stands alone where the plan has
     * no sentence. Anything else (a call or an entry that cannot be
     * written, a call and an entry that are both there): the sentence as it
     * is.
     *
     * What the model waits for follows, but where the run prints a line
     * for the model's call, which then carries it.
     *
     * @return list<string>
     */
    private function report(PolicyPlan $plan, string $mode, ?RegistrationPlan $registration): array
    {
        $note = $plan->notInForce === null ? [] : [$plan->notInForce];
        $hinted = $plan->notInForce === null ? [] : [$plan->notInForce.($plan->package === null ? '' : self::REGISTER_IT)];

        if ($registration === null) {
            return $hinted;
        }

        $line = $registration->of($plan->model);
        $waits = self::waits($registration, $plan->model);

        if ($line === null) {
            return [...$hinted, ...$waits];
        }

        if ($line->state === RegistrationState::Due && $mode !== self::PRODUCTION) {
            $waits = [];
        }

        if ($line->state === RegistrationState::Another) {
            return [...$note, sprintf(self::NAMES_ANOTHER, $this->providerName($registration), (string) $line->named), ...$waits];
        }

        if ($registration->bringsIntoForce($plan->model)) {
            return $waits;
        }

        return [...$note, ...$waits];
    }

    /**
     * The provider's file as a line names it: from the project root.
     */
    private function providerName(RegistrationPlan $plan): string
    {
        return $plan->providerFile === null ? '' : $this->layout->relative($plan->providerFile);
    }

    /**
     * What a model waits for, in the order it is said. The plan holds it
     * under the model's name as the policy plan spells it.
     *
     * @return list<string>
     */
    private static function waits(RegistrationPlan $registration, string $model): array
    {
        foreach ($registration->waiting as $waiting => $phrases) {
            if (self::named((string) $waiting) === self::named($model)) {
                return $phrases;
            }
        }

        return [];
    }

    /**
     * Whether the registration names a model as one to look at: it waits,
     * or its call cannot be written.
     */
    private static function isHeldUp(RegistrationPlan $registration, string $model): bool
    {
        return self::waits($registration, $model) !== []
            || $registration->of($model)?->state === RegistrationState::Blocked;
    }

    /**
     * The command of a waiting phrase: what follows its colon.
     */
    private static function command(string $phrase): string
    {
        $at = strpos($phrase, ': ');

        return $at === false ? $phrase : substr($phrase, $at + 2);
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

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Commands;

use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\RowReading;
use FinityLabs\FinProtector\Checks\StillOpen;
use FinityLabs\FinProtector\Checks\SuperAdminReading;
use FinityLabs\FinProtector\Commands\Concerns\WritesLines;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\RegistrationState;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\ClosingNotice;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Generator\ModelNames;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\PolicyApplier;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\PolicyProbe;
use FinityLabs\FinProtector\Generator\RegistrationApplier;
use FinityLabs\FinProtector\Generator\RegistrationPlan;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Generator\RowPlan;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Console\Command;
use Illuminate\Console\Prohibitable;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

/**
 * Writes the policies of the models that have a Filament resource: a new
 * file for a model that has none, and the missing methods for a policy
 * that is there. It registers each policy Laravel would not find by name,
 * in a provider of its own that it adds to the app's provider list. Then
 * it creates the permission rows that are missing, for the guard of each
 * panel. It never asks a question, so it runs the same in a terminal and
 * in a pipeline.
 *
 * One reading of the registry gives one plan per model, one plan for the
 * registration and one row plan per guard, and this command prints or
 * applies exactly those: a dry run prints them and writes nothing, a real
 * run applies each and prints it as it went. In production no file is
 * written and the rows are created all the same. After a run that wrote a
 * file, a fresh PHP process is asked what Laravel has in force, because
 * the process that wrote cannot see its own new files.
 *
 * A run that gives a model its first policy in force closes that model's
 * resources, which were open to every panel user. It says how many it
 * closes and how many roles hold one of their permissions, and a dry run
 * says the same beforehand. It asks nothing about it and remembers nothing.
 *
 * A run over the whole app ends with how many errors and warnings it leaves
 * open, in the check's own numbers, and with nothing where none is left. And
 * every run that reads the rows says how many of them nothing declares.
 * Neither line changes how the run ends.
 *
 * With --rows it is the deploy run: it creates the rows and does nothing
 * about a file. That run loads no policy class and reads no policy file, it
 * runs in production as anywhere, and prohibit() does not stop it: the
 * switch is for the run that writes files.
 *
 * It ends with 0, with 1 where something the run had to write was not
 * written, and with 2 where it could not run. Every sentence it prints is
 * written here or in PlanLines, in English.
 */
class GenerateCommand extends Command
{
    use Prohibitable;
    use WritesLines;

    protected $signature = 'fin-protector:generate
        {name?* : A model or a resource, by its full or its short class name}
        {--dry-run : Print what a run would do and write nothing}
        {--force : Replace the methods written in the policies of the named models with the generated ones}
        {--rows : Create the missing permission rows; reads and writes no policy file}';

    protected $description = 'Write a policy for each resource model or add the methods its policy lacks, register what Laravel would not find, and create the permission rows';

    private const FORCE_NEEDS_A_NAME = '--force needs the name of a model or a resource.';

    private const ROWS_WITH_FORCE = '--rows cannot be combined with --force: --force is about methods.';

    private const ROWS_NOT_CREATED = 'The rows could not be created: %s.';

    private const ROWS_DRY_RUN = 'Dry run: no row was created.';

    private const NO_SUCH_NAME = 'No model or resource is named %s.';

    private const SEVERAL_MODELS = '%s names more than one model:';

    private const NOTHING_TO_GENERATE = 'Nothing to generate.';

    private const DRY_RUN = 'Dry run: nothing was written.';

    private const PRODUCTION = 'Production: no file was written.';

    private const REPLACED = '%d %s replaced in %d %s.';

    private const RESOLVES = 'Laravel resolves the written policy for %d of %d models.';

    private const NOT_CHECKED = 'The written policies could not be checked: %s.';

    private const DOES_NOT_LOAD = 'Does not load';

    private const NOT_IN_FORCE = 'Not in force';

    private const NOT_CALLABLE = 'Not callable';

    private const NOT_ANSWERED = 'Not checked';

    private const IN_FORCE = 'In force';

    private const GIVES_NONE = 'Laravel gives no policy for %s';

    private const GIVES_ANOTHER = 'Laravel gives %s for %s';

    private const LOADS_FROM = 'Laravel loads %s from %s';

    private const LOADS_FROM_NO_FILE = 'Laravel loads %s from no file';

    private const NO_ANSWER = 'the fresh process gave no answer for %s';

    private const IS_FOR = '%s for %s';

    private PlanLines $lines;

    private HostLayout $layout;

    private PolicyApplier $applier;

    private PolicyProbe $probe;

    private RowPlanner $rowPlanner;

    private RegistrationPlanner $registrationPlanner;

    private RegistrationApplier $registrationApplier;

    /**
     * What a check finds before this run writes anything; null in a run for
     * named models, which says nothing of what it leaves open.
     *
     * @var list<CheckFinding>|null
     */
    private ?array $found = null;

    /**
     * How many rows of the whole app nothing declares, read before this run
     * creates any.
     */
    private int $undeclared = 0;

    public function handle(PolicyPlanner $planner, PolicyApplier $applier, PolicyProbe $probe, PlanLines $lines, HostLayout $layout): int
    {
        $rows = (bool) $this->option('rows');
        $force = (bool) $this->option('force');

        // The two options are looked at before anything is read.
        if ($rows && $force) {
            $this->components->error(self::ROWS_WITH_FORCE);

            return self::INVALID;
        }

        // The switch stops the run that writes files. It is asked only there, because asking prints the warning. The registry is not read before this and nothing is written: a prohibited run leaves the host as it found it.
        if (! $rows && $this->isProhibited()) {
            return self::FAILURE;
        }

        $names = array_values(array_filter((array) $this->argument('name'), 'is_string'));

        if ($force && $names === []) {
            $this->components->error(self::FORCE_NEEDS_A_NAME);

            return self::INVALID;
        }

        $this->lines = $lines;
        $this->layout = $layout;
        $this->applier = $applier;
        $this->probe = $probe;

        if ($rows) {
            return $this->rowRun($names);
        }

        $named = $this->named($names, $this->laravel->make(PermissionRegistry::class));

        if ($named === null) {
            return self::INVALID;
        }

        $plans = $planner->plan($named === [] ? null : $named, $force ? $named : []);

        // The registration is planned from the policy plans as they were made, in every kind of run: it is what a dry run prints, and it settles what each model's line says of a policy that is not in force.
        $this->registrationPlanner = $this->laravel->make(RegistrationPlanner::class);
        $this->registrationApplier = $this->laravel->make(RegistrationApplier::class);

        $registration = $this->registrationPlanner->plan($plans);

        // The rows are planned for the same models, on the registry the policy plans were read from: one reading decides the run's files and its rows.
        $this->rowPlanner = $this->laravel->make(RowPlanner::class);

        $rowPlans = $this->rowPlanner->plan($named === [] ? null : $named);

        // Both are read before anything is written: the process that writes a policy cannot see it afterwards, and a row this run creates is not among the ones it found.
        $this->found = $named === [] ? [...$this->laravel->make(Checker::class)->found($plans, $registration, $rowPlans), ...$this->superAdmin($rowPlans)] : null;
        $this->undeclared = $this->countUndeclared($named === [] ? $rowPlans : $this->rowPlanner->plan(null));

        $this->newLine();

        $this->apart = true;

        return match ($this->mode()) {
            PlanLines::DRY_RUN => $this->dryRun($plans, $registration, $rowPlans),
            PlanLines::PRODUCTION => $this->productionRun($plans, $registration, $rowPlans),
            default => $this->realRun($plans, $registration, $rowPlans),
        };
    }

    /**
     * The models the names stand for, each once: none where no name was
     * given, and null where a name stands for no model or for more than
     * one. Every name is read before anything is planned, and every name
     * that is wrong is said.
     *
     * A name is the full or the short class name of a model or of one of
     * its resources, without regard to case, with a forward slash taken for
     * a backslash and a leading one dropped. A resource whose model class
     * does not exist is named by its own class, as its plan is.
     *
     * The names are read from the registry handed over, so each kind of run
     * resolves them against the reading it plans on.
     *
     * @param  list<string>  $names
     *
     * @return list<string>|null
     */
    private function named(array $names, PermissionRegistry $registry): ?array
    {
        if ($names === []) {
            return [];
        }

        $known = (new ModelNames)->known($registry);
        $models = [];
        $wrong = false;

        foreach ($names as $name) {
            $found = array_keys($known[ModelNames::spelled($name)] ?? []);

            if (count($found) === 1) {
                $models[$found[0]] = true;

                continue;
            }

            $wrong = true;

            if ($found === []) {
                $this->components->error(sprintf(self::NO_SUCH_NAME, OutputFormatter::escape($name)));

                continue;
            }

            $this->components->error(sprintf(self::SEVERAL_MODELS, OutputFormatter::escape($name)));
            $this->components->bulletList(array_map(OutputFormatter::escape(...), $found));
            $this->newLine();
        }

        return $wrong ? null : array_map('strval', array_keys($models));
    }

    /**
     * The deploy run: one plan per guard of the panels, created or, in a
     * dry run, printed as what would be. The names and the plans are read
     * from a registry of the run's own that asks no policy, so no policy
     * class is loaded and no policy file is read, and nothing is asked of
     * the scoped registry. No file is written and no process is started.
     *
     * Where the rows cannot be looked at, a dry run says so for each guard
     * and a real run could not run. A write that is refused leaves no row
     * of the run and is said on every guard's line.
     *
     * @param  list<string>  $names
     */
    private function rowRun(array $names): int
    {
        $planner = RowPlanner::withoutPolicies($this->laravel);
        $named = $this->named($names, $planner->registry());

        if ($named === null) {
            return self::INVALID;
        }

        $dry = (bool) $this->option('dry-run');
        $mode = $dry ? PlanLines::DRY_RUN : PlanLines::RUN;
        $plans = $planner->plan($named === [] ? null : $named);
        $why = null;

        foreach ($plans as $plan) {
            $why ??= $this->lines->whyNoRows($plan);
        }

        if ($why !== null && ! $dry) {
            $this->components->error(sprintf(self::ROWS_NOT_CREATED, $why));

            return self::INVALID;
        }

        if ($why === null) {
            $this->undeclared = $this->countUndeclared($named === [] ? $plans : $planner->plan(null));
        }

        if ($why === null && ! $dry) {
            $plans = $planner->apply($plans);
        }

        $this->newLine();

        $this->apart = true;

        foreach ($plans as $plan) {
            foreach ($this->lines->rows($plan, $mode) as $line) {
                $this->say($line, $line['quiet']);
            }
        }

        if ($why !== null) {
            if (! $this->apart) {
                $this->newLine();
            }

            return self::SUCCESS;
        }

        $due = array_sum(array_map(static fn (RowPlan $plan): int => count($plan->due), $plans));

        $this->close([
            ...($dry && $due > 0 ? [self::ROWS_DRY_RUN] : []),
            ...$this->undeclaredLine(),
            $this->lines->rowCount($plans, $mode),
        ]);

        foreach ($plans as $plan) {
            if ($plan->failed !== null) {
                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /**
     * The kind of run. A dry run is one wherever it runs; a run that would
     * write is held back in production.
     */
    private function mode(): string
    {
        if ($this->option('dry-run')) {
            return PlanLines::DRY_RUN;
        }

        return $this->getLaravel()->environment() === 'production' ? PlanLines::PRODUCTION : PlanLines::RUN;
    }

    /**
     * Prints the plans as what a run would do, and applies none: the
     * models' lines, then the calls and the entry a run would write, then
     * the rows it would create. Under each plan that would replace methods
     * stand those methods as the file has them.
     *
     * It ends with 0 whatever it prints, also where the rows could not be
     * looked at, or a call or the entry cannot be written.
     *
     * @param  list<PolicyPlan>  $plans
     * @param  list<RowPlan>  $rows
     */
    private function dryRun(array $plans, RegistrationPlan $registration, array $rows): int
    {
        foreach ($plans as $plan) {
            $this->sayWarning($plan);
            $this->sayPlan($plan, PlanLines::DRY_RUN, $registration);

            $standing = $this->lines->standing($plan);

            foreach ($standing as $line) {
                $this->plain($line);
            }

            if ($standing !== []) {
                $this->newLine();

                $this->apart = true;
            }
        }

        $this->sayRegistration($registration, PlanLines::DRY_RUN);

        $this->sayRows($rows, PlanLines::DRY_RUN);

        $this->close([
            ...$this->notice(PlanLines::DRY_RUN, $plans, $registration, $rows),
            ...match (true) {
                self::writesAny($plans), $registration->writes(), self::rowsDue($rows) => [self::DRY_RUN],
                self::nothingDue($plans, $registration, $rows) => [self::NOTHING_TO_GENERATE],
                default => [],
            },
            ...$this->undeclaredLine(),
            $this->lines->count($plans, PlanLines::DRY_RUN, [], $rows, $registration),
            ...$this->openLine(PlanLines::DRY_RUN, $plans, $registration, $rows),
        ]);

        return self::SUCCESS;
    }

    /**
     * Prints the policy plans and the registration as what is missing: in
     * production no file is written, so neither is the provider, a call or
     * the entry. The rows are created as in any run that writes. It fails
     * where a file, a call or the entry is due, something is refused, or
     * rows that were due were not made.
     *
     * @param  list<PolicyPlan>  $plans
     * @param  list<RowPlan>  $rows
     */
    private function productionRun(array $plans, RegistrationPlan $registration, array $rows): int
    {
        $refused = false;

        foreach ($plans as $plan) {
            $this->sayWarning($plan);
            $this->sayPlan($plan, PlanLines::PRODUCTION, $registration);

            $refused = $refused || $plan->refused !== [];
        }

        $this->sayRegistration($registration, PlanLines::PRODUCTION);

        $rows = $this->writeRows($rows);

        $due = self::writesAny($plans) || $registration->writes();

        $this->close([
            ...match (true) {
                $due => [self::PRODUCTION],
                self::nothingDue($plans, $registration, $rows) => [self::NOTHING_TO_GENERATE],
                default => [],
            },
            ...$this->undeclaredLine(),
            $this->lines->count($plans, PlanLines::PRODUCTION, [], $rows, $registration),
            ...$this->openLine(PlanLines::PRODUCTION, $plans, $registration, $rows),
        ]);

        return $due || $refused || self::rowsLeftOpen($rows) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Applies the plans, a step at a time and in the order the work is
     * done: the policy files, then the provider and its entry in the list,
     * then the rows, then the fresh process, which is asked once and only
     * where a policy file, a call or the entry was written. Each step
     * prints its lines as it goes.
     *
     * What is registered is planned again from the policy plans as they
     * went: a new policy that could not be written has no file on disk and
     * gets no call, and a policy whose add could not be written is
     * registered as it is. What each model's own line says was settled
     * beforehand, from the plan as it was made, which is what a dry run
     * prints.
     *
     * It fails where a write that was due was not made: a file, a method,
     * or the rows, which are skipped where the database or its tables are
     * not there. A call or an entry that cannot be written is said with
     * what to add and does not fail the run. The files a run wrote stay
     * written whatever became of its rows.
     *
     * @param  list<PolicyPlan>  $plans
     * @param  list<RowPlan>  $rows
     */
    private function realRun(array $plans, RegistrationPlan $registration, array $rows): int
    {
        [$applied, $failed] = $this->writePolicies($plans, $registration);

        $went = $this->registrationApplier->apply($this->registrationPlanner->plan($applied));

        $this->sayRegistration($went, PlanLines::RUN);

        // The notice counts a role by the rows that were there before this run made any: the plans as they were read.
        $rowsBefore = $rows;

        $rows = $this->writeRows($rows);

        $written = array_values(array_filter($applied, static fn (PolicyPlan $plan): bool => $plan->writes()));
        $asked = self::toAskAbout($applied, $went);
        $checked = $asked === []
            ? ['failed' => false, 'named' => [], 'said' => [], 'checked' => true, 'reason' => null, 'inForce' => [], 'notCallable' => []]
            : $this->check($asked, $went);

        $notice = $this->notice(PlanLines::RUN, $applied, $went, $rowsBefore, ['checked' => $checked['checked'], 'reason' => $checked['reason'], 'inForce' => $checked['inForce']]);

        $closing = [...$checked['said'], ...$notice];

        if (self::nothingDue($plans, $registration, $rows)) {
            $closing[] = self::NOTHING_TO_GENERATE;
        }

        $replaced = array_values(array_filter($written, static fn (PolicyPlan $plan): bool => $plan->action === PlanAction::Replace));

        if ($replaced !== []) {
            $methods = array_sum(array_map(static fn (PolicyPlan $plan): int => count($plan->replace), $replaced));

            $closing[] = sprintf(self::REPLACED, $methods, $methods === 1 ? 'method' : 'methods', count($replaced), count($replaced) === 1 ? 'file' : 'files');
        }

        $this->close([
            ...$closing,
            ...$this->undeclaredLine(),
            $this->lines->count($applied, PlanLines::RUN, $checked['named'], $rows, $went),
            ...$this->openLine(PlanLines::RUN, $applied, $went, $rows, ['checked' => $checked['checked'], 'inForce' => $checked['inForce'], 'notCallable' => $checked['notCallable']]),
        ]);

        return $failed || $checked['failed'] || self::rowsLeftOpen($rows) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The step of the policy files: applies the plans one by one. A model
     * that looks moved is named before its new policy is written; every
     * other line says what was done.
     *
     * @param  list<PolicyPlan>  $plans
     * @param  RegistrationPlan  $registration  the registration as it was planned before the first write
     *
     * @return array{0: list<PolicyPlan>, 1: bool} the plans as they went, and whether something was refused
     */
    private function writePolicies(array $plans, RegistrationPlan $registration): array
    {
        $applied = [];
        $failed = false;

        foreach ($plans as $plan) {
            $this->sayWarning($plan);

            $done = $this->applier->apply($plan);

            $this->sayPlan($done, PlanLines::RUN, $registration);

            $applied[] = $done;
            $failed = $failed || $done->refused !== [];
        }

        return [$applied, $failed];
    }

    /**
     * The step of the rows: creates the rows that are due, for every guard
     * in one transaction, and prints each guard's lines as it went. Where
     * the rows could not be looked at nothing is tried, and the guard's
     * line says why they were skipped.
     *
     * @param  list<RowPlan>  $rows
     *
     * @return list<RowPlan> the plans as they went
     */
    private function writeRows(array $rows): array
    {
        $rows = $this->rowPlanner->apply($rows);

        $this->sayRows($rows, PlanLines::RUN);

        return $rows;
    }

    /**
     * The plans the fresh process is asked about: every model whose policy
     * file or call this run wrote, and every model whose call was there in
     * a provider whose entry this run added, because the entry is what
     * brings that policy into force. A model whose call names another
     * class is not asked about: that call is not this run's.
     *
     * @param  list<PolicyPlan>  $applied  the policy plans as they went
     * @param  RegistrationPlan  $went  the registration as it went
     *
     * @return list<PolicyPlan>
     */
    private static function toAskAbout(array $applied, RegistrationPlan $went): array
    {
        $listed = $went->entry === RegistrationState::Due && $went->listResult !== null;

        return array_values(array_filter($applied, static function (PolicyPlan $plan) use ($went, $listed): bool {
            $line = $went->of($plan->model);

            if ($line?->state === RegistrationState::Another) {
                return false;
            }

            if ($plan->writes()) {
                return true;
            }

            return $plan->file !== null && $line !== null && match ($line->state) {
                RegistrationState::Due => $went->providerResult !== null,
                RegistrationState::There => $listed,
                default => false,
            };
        }));
    }

    /**
     * What Laravel has in force for the policies this run wrote or
     * registered, as a fresh process says it: a line for each that is not
     * the policy in force, does not load, or holds a written method Laravel
     * cannot call; and one sentence with the count.
     *
     * @param  list<PolicyPlan>  $written  the plans to ask about
     * @param  RegistrationPlan  $went  the registration as it went
     *
     * @return array{failed: bool, named: list<string>, said: list<string>, checked: bool, reason: string|null, inForce: array<string, bool>, notCallable: array<string, list<string>>} failed: a class does not load or a written method cannot be called; named: the models with a line; said: the sentence; checked: the process answered; reason: why it did not, on one line and without a full stop; inForce: for each model asked about, whether the run's verdict is that its policy is the one in force, which it also is where a written method cannot be called; notCallable: for each model asked about, the written methods Laravel cannot call, and every one of them where nothing is known of the policy
     */
    private function check(array $written, RegistrationPlan $went): array
    {
        $answer = $this->probe->ask();

        if (! $answer['checked']) {
            $reason = rtrim(Text::oneLine((string) $answer['reason']), '.');

            return [
                'failed' => false,
                'named' => [],
                'said' => [sprintf(self::NOT_CHECKED, $reason)],
                'checked' => false,
                'reason' => $reason,
                'inForce' => array_fill_keys(array_map(static fn (PolicyPlan $plan): string => $plan->model, $written), false),
                'notCallable' => array_combine(array_map(static fn (PolicyPlan $plan): string => $plan->model, $written), array_map(self::wrote(...), $written)),
            ];
        }

        $states = self::byName($answer['states']);
        $dead = self::byName($answer['dead']);
        $authoritative = $this->probe->classmapIsAuthoritative();
        $resolved = 0;
        $inForce = [];
        $notCallable = [];
        $failed = false;
        $named = [];

        foreach ($written as $plan) {
            $file = $this->layout->relative((string) $plan->file);
            $model = ModelNames::spelled($plan->model);
            $verdict = $this->verdict($plan, $states[$model] ?? null, $dead[$model] ?? null, $this->lines->afterNotInForce($plan, $went, $authoritative));

            $inForce[$plan->model] = in_array($verdict['word'], [self::IN_FORCE, self::NOT_CALLABLE], true);
            $notCallable[$plan->model] = $verdict['notCallable'];

            if ($verdict['word'] === self::IN_FORCE) {
                $resolved++;

                $this->say(['left' => self::IN_FORCE.' '.$file, 'right' => $verdict['says']], true);

                continue;
            }

            $this->say(['left' => $verdict['word'].' '.$file, 'right' => $verdict['says']]);

            $named[] = $plan->model;
            $failed = $failed || in_array($verdict['word'], [self::DOES_NOT_LOAD, self::NOT_CALLABLE], true);
        }

        return [
            'failed' => $failed,
            'named' => $named,
            'said' => [sprintf(self::RESOLVES, $resolved, count($written))],
            'checked' => true,
            'reason' => null,
            'inForce' => $inForce,
            'notCallable' => $notCallable,
        ];
    }

    /**
     * One plan against what the fresh process said of its model: the first
     * word of its line, the line's detail, and the written methods Laravel
     * cannot call. Of a policy that does not load and of a model the process
     * gave no answer for nothing is known, so every written method is there.
     *
     * Only methods the run wrote are asked for. A skipped plan wrote none:
     * the applier hands it back with its methods still on it where a write
     * was refused, and its own line has said what was not written.
     *
     * @param  array{policy: string|null, file: string|null, callable: list<string>}|null  $state
     * @param  string  $hint  what ends a line about a policy that is not in force
     *
     * @return array{word: string, says: string, notCallable: list<string>}
     */
    private function verdict(PolicyPlan $plan, ?array $state, ?string $death, string $hint): array
    {
        if ($death !== null) {
            return ['word' => self::DOES_NOT_LOAD, 'says' => Text::oneLine($death), 'notCallable' => self::wrote($plan)];
        }

        if ($state === null) {
            return ['word' => self::NOT_ANSWERED, 'says' => sprintf(self::NO_ANSWER, $plan->model), 'notCallable' => self::wrote($plan)];
        }

        if ($state['policy'] === null) {
            return ['word' => self::NOT_IN_FORCE, 'says' => sprintf(self::GIVES_NONE, $plan->model).$hint, 'notCallable' => []];
        }

        if (ModelNames::spelled($state['policy']) !== ModelNames::spelled((string) $plan->policy)) {
            return ['word' => self::NOT_IN_FORCE, 'says' => sprintf(self::GIVES_ANOTHER, $state['policy'], $plan->model).$hint, 'notCallable' => []];
        }

        if ($state['file'] === null) {
            return ['word' => self::NOT_IN_FORCE, 'says' => sprintf(self::LOADS_FROM_NO_FILE, $state['policy']).$hint, 'notCallable' => []];
        }

        if ($this->layout->real($state['file']) !== $this->layout->real((string) $plan->file)) {
            return ['word' => self::NOT_IN_FORCE, 'says' => sprintf(self::LOADS_FROM, $state['policy'], $this->layout->relative($state['file'])).$hint, 'notCallable' => []];
        }

        $callable = array_map('strtolower', $state['callable']);
        $notCallable = array_values(array_filter(
            self::wrote($plan),
            static fn (string $method): bool => ! in_array(strtolower($method), $callable, true),
        ));

        if ($notCallable !== []) {
            return ['word' => self::NOT_CALLABLE, 'says' => implode(', ', $notCallable), 'notCallable' => $notCallable];
        }

        return ['word' => self::IN_FORCE, 'says' => sprintf(self::IS_FOR, $state['policy'], $plan->model), 'notCallable' => []];
    }

    /**
     * The methods the run wrote into the model's policy: none where the
     * write was refused, though the plan still has them.
     *
     * @return list<string>
     */
    private static function wrote(PolicyPlan $plan): array
    {
        return $plan->action === PlanAction::Skip ? [] : array_map('strval', [...array_keys($plan->replace), ...array_keys($plan->add)]);
    }

    /**
     * The line that stands above a plan's own, where it has one.
     */
    private function sayWarning(PolicyPlan $plan): void
    {
        $warning = $this->lines->warning($plan);

        if ($warning !== null) {
            $this->say($warning);
        }
    }

    private function sayPlan(PolicyPlan $plan, string $mode, RegistrationPlan $registration): void
    {
        $line = $this->lines->line($plan, $mode, $this->output->isVerbose(), $registration);

        $this->say($line, $line['quiet']);
    }

    /**
     * The registration as its lines: the calls, then the entry.
     */
    private function sayRegistration(RegistrationPlan $registration, string $mode): void
    {
        foreach ($this->lines->registration($registration, $mode) as $line) {
            $this->say($line, $line['quiet']);
        }
    }

    /**
     * The row plans as their lines, guard by guard.
     *
     * @param  list<RowPlan>  $rows
     */
    private function sayRows(array $rows, string $mode): void
    {
        foreach ($rows as $plan) {
            foreach ($this->lines->rows($plan, $mode) as $line) {
                $this->say($line, $line['quiet']);
            }
        }
    }

    /**
     * What the run says of the resources it closes, as the plain lines of
     * this run: a sentence meant for a run that asks for more is left out
     * of any other.
     *
     * @param  list<PolicyPlan>  $plans  in a real run, the plans as they went
     * @param  list<RowPlan>  $rows  the row plans as they were made, before any row was created
     * @param  array{checked: bool, reason: string|null, inForce: array<string, bool>}|null  $answer  what the fresh process said, as check() read it; null in a dry run
     *
     * @return list<string>
     */
    private function notice(string $mode, array $plans, RegistrationPlan $registration, array $rows, ?array $answer = null): array
    {
        $said = [];

        foreach ($this->laravel->make(ClosingNotice::class)->sentences($mode, $plans, $registration, $rows, $answer) as $sentence) {
            if (! $sentence['quiet'] || $this->output->isVerbose()) {
                $said[] = $sentence['text'];
            }
        }

        return $said;
    }

    /**
     * How many errors and warnings the run leaves open, as its last line:
     * none where nothing is left, and none in a run for named models.
     *
     * @param  list<PolicyPlan>  $plans  in a real run, the plans as they went
     * @param  list<RowPlan>  $rows  after the write, where there was one
     * @param  array{checked: bool, inForce: array<string, bool>, notCallable: array<string, list<string>>}|null  $answer  what the fresh process said, as check() read it; null where none is asked
     *
     * @return list<string>
     */
    private function openLine(string $mode, array $plans, RegistrationPlan $registration, array $rows, ?array $answer = null): array
    {
        if ($this->found === null) {
            return [];
        }

        $open = $this->laravel->make(StillOpen::class);
        $line = $open->line($mode, $open->left($mode, $this->found, $plans, $registration, $rows, $answer));

        return $line === null ? [] : [$line];
    }

    /**
     * The line about the rows nothing declares, where there are any.
     *
     * @return list<string>
     */
    private function undeclaredLine(): array
    {
        $line = $this->lines->undeclared($this->undeclared);

        return $line === null ? [] : [$line];
    }

    /**
     * What the check says of the super admin role the config names. A run
     * makes no role, so what is found before it is open after it. Tables of
     * the roles that cannot be read are no reason for a run to end: it then
     * says only what takes no table to know.
     *
     * @param  list<RowPlan>  $rowPlans
     *
     * @return list<CheckFinding>
     */
    private function superAdmin(array $rowPlans): array
    {
        $reading = $this->laravel->make(SuperAdminReading::class);

        try {
            return $reading->findings($rowPlans);
        } catch (Throwable) {
            return $reading->findings([]);
        }
    }

    /**
     * How many rows nothing declares on the guards of the plans given. A
     * number the database does not give, as where the role tables are gone,
     * is no reason for a run to end: it then says nothing of such rows.
     *
     * @param  list<RowPlan>  $wholeApp  the plans of the whole app: beside those of a few models every other key's row would be one nothing declares
     */
    private function countUndeclared(array $wholeApp): int
    {
        try {
            return array_sum(array_map(static fn (array $rows): int => count($rows['undeclared']), $this->laravel->make(RowReading::class)->of($wholeApp)));
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param  list<PolicyPlan>  $plans
     */
    private static function writesAny(array $plans): bool
    {
        foreach ($plans as $plan) {
            if ($plan->writes()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a row is due on a guard.
     *
     * @param  list<RowPlan>  $rows
     */
    private static function rowsDue(array $rows): bool
    {
        foreach ($rows as $plan) {
            if ($plan->due !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the run has nothing to write: no file is due, no call and no
     * entry is due, and every guard's rows were looked at and none is due.
     * A call or an entry that cannot be written is due all the same. Where
     * the rows could not be looked at, nobody knows that none is due. And a
     * run that could not make a model's policy does not know what is due for
     * it.
     *
     * @param  list<PolicyPlan>  $plans
     * @param  RegistrationPlan  $registration  the registration as it was planned
     * @param  list<RowPlan>  $rows
     */
    private static function nothingDue(array $plans, RegistrationPlan $registration, array $rows): bool
    {
        if (self::writesAny($plans)) {
            return false;
        }

        foreach ($plans as $plan) {
            if (PolicyPlanner::couldNotBeMade($plan)) {
                return false;
            }
        }

        $open = [RegistrationState::Due, RegistrationState::Blocked];

        if (in_array($registration->entry, $open, true)) {
            return false;
        }

        foreach ($registration->registrations as $line) {
            if (in_array($line->state, $open, true)) {
                return false;
            }
        }

        foreach ($rows as $plan) {
            if ($plan->state !== RowsState::Ready || $plan->due !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether rows that a run had to make were not made: a guard's rows
     * were skipped because the database or its tables are not there, or the
     * write was refused.
     *
     * @param  list<RowPlan>  $rows  the plans as they went
     */
    private static function rowsLeftOpen(array $rows): bool
    {
        foreach ($rows as $plan) {
            if ($plan->state !== RowsState::Ready || $plan->failed !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the fresh process said by model, under each model's name as it
     * is compared.
     *
     * @template TSaid
     *
     * @param  array<string, TSaid>  $byModel
     *
     * @return array<string, TSaid>
     */
    private static function byName(array $byModel): array
    {
        $named = [];

        foreach ($byModel as $model => $said) {
            $named[ModelNames::spelled((string) $model)] = $said;
        }

        return $named;
    }
}

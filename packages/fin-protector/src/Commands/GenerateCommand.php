<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Commands;

use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\PolicyApplier;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\PolicyProbe;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use Illuminate\Console\Command;
use Illuminate\Console\Prohibitable;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Writes the policies of the models that have a Filament resource: a new
 * file for a model that has none, and the missing methods for a policy
 * that is there. It never asks a question, so it runs the same in a
 * terminal and in a pipeline.
 *
 * The planner makes one plan per model and this command prints or applies
 * that list: a dry run and a run in production print it, a real run applies
 * each plan and prints it as it went. After a run that wrote, a fresh PHP
 * process is asked what Laravel has in force, because the process that
 * wrote cannot see its own new files.
 *
 * It ends with 0, with 1 where something the run had to write was not
 * written, and with 2 where it could not run. Every sentence it prints is
 * written here or in PlanLines, in English.
 */
class GenerateCommand extends Command
{
    use Prohibitable;

    protected $signature = 'fin-protector:generate
        {name?* : A model or a resource, by its full or its short class name}
        {--dry-run : Print what a run would do and write nothing}
        {--force : Replace the methods written in the policies of the named models with the generated ones}';

    protected $description = 'Write a policy for each resource model, or add the methods its policy lacks';

    private const FORCE_NEEDS_A_NAME = '--force needs the name of a model or a resource.';

    private const NO_SUCH_NAME = 'No model or resource is named %s.';

    private const SEVERAL_MODELS = '%s names more than one model:';

    private const NOTHING_TO_GENERATE = 'Nothing to generate.';

    private const DRY_RUN = 'Dry run: nothing was written.';

    private const PRODUCTION = 'Production: nothing was written.';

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

    private const REGISTER_IT = ': register it with Gate::policy()';

    private const DUMP_AUTOLOAD = ': run composer dump-autoload';

    /**
     * The margin of a plain line: the one a two-column line has.
     */
    private const MARGIN = '  ';

    private PlanLines $lines;

    private HostLayout $layout;

    private PolicyApplier $applier;

    private PolicyProbe $probe;

    /**
     * Whether the last thing printed was an empty line.
     */
    private bool $apart = true;

    public function handle(PolicyPlanner $planner, PolicyApplier $applier, PolicyProbe $probe, PlanLines $lines, HostLayout $layout): int
    {
        // The registry is not read before this and nothing is written: a prohibited command leaves the host as it found it.
        if ($this->isProhibited()) {
            return self::FAILURE;
        }

        $names = array_values(array_filter((array) $this->argument('name'), 'is_string'));
        $force = (bool) $this->option('force');

        if ($force && $names === []) {
            $this->components->error(self::FORCE_NEEDS_A_NAME);

            return self::INVALID;
        }

        $this->lines = $lines;
        $this->layout = $layout;
        $this->applier = $applier;
        $this->probe = $probe;

        $named = $this->named($names, $planner);

        if ($named === null) {
            return self::INVALID;
        }

        $plans = $planner->plan($named === [] ? null : $named, $force ? $named : []);

        $this->newLine();

        $this->apart = true;

        return match ($this->mode()) {
            PlanLines::DRY_RUN => $this->dryRun($plans),
            PlanLines::PRODUCTION => $this->productionRun($plans),
            default => $this->realRun($plans),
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
     * @param  list<string>  $names
     *
     * @return list<string>|null
     */
    private function named(array $names, PolicyPlanner $planner): ?array
    {
        if ($names === []) {
            return [];
        }

        $known = $this->knownNames($planner);
        $models = [];
        $wrong = false;

        foreach ($names as $name) {
            $found = array_keys($known[self::spelled($name)] ?? []);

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
     * Every name a model can be asked for by, in lower case, with the
     * models it stands for.
     *
     * @return array<string, array<string, true>>
     */
    private function knownNames(PolicyPlanner $planner): array
    {
        $known = [];

        foreach ($planner->models() as $model => $entries) {
            foreach ([(string) $model, ...array_map(static fn ($entry): string => $entry->entity->class, $entries)] as $class) {
                $known[self::spelled($class)][(string) $model] = true;
                $known[self::spelled(class_basename($class))][(string) $model] = true;
            }
        }

        // The planner lists such a resource under no model, and plans it under its own class.
        foreach ($this->laravel->make(PermissionRegistry::class)->entities() as $entry) {
            if ($entry->entity->type === EntityType::Resource && $entry->entity->model === null) {
                $class = $entry->entity->class;

                $known[self::spelled($class)][$class] = true;
                $known[self::spelled(class_basename($class))][$class] = true;
            }
        }

        return $known;
    }

    /**
     * A name as it is compared: with backslashes, without a leading one,
     * in lower case.
     */
    private static function spelled(string $name): string
    {
        return strtolower(ltrim(str_replace('/', '\\', trim($name)), '\\'));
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
     * Prints the plans as what a run would do. Under each plan that would
     * replace methods stand those methods as the file has them.
     *
     * @param  list<PolicyPlan>  $plans
     */
    private function dryRun(array $plans): int
    {
        foreach ($plans as $plan) {
            $this->sayWarning($plan);
            $this->sayPlan($plan, PlanLines::DRY_RUN);

            $standing = $this->lines->standing($plan);

            foreach ($standing as $line) {
                $this->plain($line);
            }

            if ($standing !== []) {
                $this->newLine();

                $this->apart = true;
            }
        }

        $this->close([
            self::writesAny($plans) ? self::DRY_RUN : self::NOTHING_TO_GENERATE,
            $this->lines->count($plans, PlanLines::DRY_RUN),
        ]);

        return self::SUCCESS;
    }

    /**
     * Prints the plans as what is missing: in production no file is
     * written. It fails where a write is due or something is refused.
     *
     * @param  list<PolicyPlan>  $plans
     */
    private function productionRun(array $plans): int
    {
        $refused = false;

        foreach ($plans as $plan) {
            $this->sayWarning($plan);
            $this->sayPlan($plan, PlanLines::PRODUCTION);

            $refused = $refused || $plan->refused !== [];
        }

        $due = self::writesAny($plans);

        $this->close([
            $due ? self::PRODUCTION : self::NOTHING_TO_GENERATE,
            $this->lines->count($plans, PlanLines::PRODUCTION),
        ]);

        return $due || $refused ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Applies the plans one by one. A model that looks moved is named
     * before its new policy is written; every other line says what was
     * done. Then the fresh process is asked, once, where a file was
     * written.
     *
     * @param  list<PolicyPlan>  $plans
     */
    private function realRun(array $plans): int
    {
        $applied = [];
        $failed = false;

        foreach ($plans as $plan) {
            $this->sayWarning($plan);

            $done = $this->applier->apply($plan);

            $this->sayPlan($done, PlanLines::RUN);

            $applied[] = $done;
            $failed = $failed || $done->refused !== [];
        }

        $written = array_values(array_filter($applied, static fn (PolicyPlan $plan): bool => $plan->writes()));
        $checked = $written === [] ? ['failed' => false, 'named' => [], 'said' => []] : $this->check($written);

        $closing = $checked['said'];

        if (! self::writesAny($plans)) {
            $closing[] = self::NOTHING_TO_GENERATE;
        }

        $replaced = array_values(array_filter($written, static fn (PolicyPlan $plan): bool => $plan->action === PlanAction::Replace));

        if ($replaced !== []) {
            $methods = array_sum(array_map(static fn (PolicyPlan $plan): int => count($plan->replace), $replaced));

            $closing[] = sprintf(self::REPLACED, $methods, $methods === 1 ? 'method' : 'methods', count($replaced), count($replaced) === 1 ? 'file' : 'files');
        }

        $closing[] = $this->lines->count($applied, PlanLines::RUN, $checked['named']);

        $this->close($closing);

        return $failed || $checked['failed'] ? self::FAILURE : self::SUCCESS;
    }

    /**
     * What Laravel has in force for the files this run wrote, as a fresh
     * process says it: a line for each written file that is not the policy
     * in force, does not load, or holds a written method Laravel cannot
     * call; and one sentence with the count.
     *
     * @param  list<PolicyPlan>  $written
     *
     * @return array{failed: bool, named: list<string>, said: list<string>} failed: a class does not load or a written method cannot be called; named: the models with a line; said: the sentence
     */
    private function check(array $written): array
    {
        $answer = $this->probe->ask();

        if (! $answer['checked']) {
            return ['failed' => false, 'named' => [], 'said' => [sprintf(self::NOT_CHECKED, rtrim(self::oneLine((string) $answer['reason']), '.'))]];
        }

        $states = self::byName($answer['states']);
        $dead = self::byName($answer['dead']);
        $hint = $this->probe->classmapIsAuthoritative() ? self::DUMP_AUTOLOAD : '';
        $inForce = 0;
        $failed = false;
        $named = [];

        foreach ($written as $plan) {
            $file = $this->layout->relative((string) $plan->file);
            $model = self::spelled($plan->model);
            $verdict = $this->verdict($plan, $states[$model] ?? null, $dead[$model] ?? null, $plan->package === null ? $hint : self::REGISTER_IT);

            if ($verdict['word'] === self::IN_FORCE) {
                $inForce++;

                $this->say(['left' => self::IN_FORCE.' '.$file, 'right' => $verdict['says']], true);

                continue;
            }

            $this->say(['left' => $verdict['word'].' '.$file, 'right' => $verdict['says']]);

            $named[] = $plan->model;
            $failed = $failed || in_array($verdict['word'], [self::DOES_NOT_LOAD, self::NOT_CALLABLE], true);
        }

        return ['failed' => $failed, 'named' => $named, 'said' => [sprintf(self::RESOLVES, $inForce, count($written))]];
    }

    /**
     * One written plan against what the fresh process said of its model:
     * the first word of its line, and the line's detail.
     *
     * @param  array{policy: string|null, file: string|null, callable: list<string>}|null  $state
     * @param  string  $hint  what ends a line about a policy that is not in force
     *
     * @return array{word: string, says: string}
     */
    private function verdict(PolicyPlan $plan, ?array $state, ?string $death, string $hint): array
    {
        if ($death !== null) {
            return ['word' => self::DOES_NOT_LOAD, 'says' => self::oneLine($death)];
        }

        if ($state === null) {
            return ['word' => self::NOT_ANSWERED, 'says' => sprintf(self::NO_ANSWER, $plan->model)];
        }

        if ($state['policy'] === null) {
            return ['word' => self::NOT_IN_FORCE, 'says' => sprintf(self::GIVES_NONE, $plan->model).$hint];
        }

        if (self::spelled($state['policy']) !== self::spelled((string) $plan->policy)) {
            return ['word' => self::NOT_IN_FORCE, 'says' => sprintf(self::GIVES_ANOTHER, $state['policy'], $plan->model).$hint];
        }

        if ($state['file'] === null) {
            return ['word' => self::NOT_IN_FORCE, 'says' => sprintf(self::LOADS_FROM_NO_FILE, $state['policy']).$hint];
        }

        if ($this->layout->real($state['file']) !== $this->layout->real((string) $plan->file)) {
            return ['word' => self::NOT_IN_FORCE, 'says' => sprintf(self::LOADS_FROM, $state['policy'], $this->layout->relative($state['file'])).$hint];
        }

        $callable = array_map('strtolower', $state['callable']);
        $notCallable = array_values(array_filter(
            array_map('strval', [...array_keys($plan->replace), ...array_keys($plan->add)]),
            static fn (string $method): bool => ! in_array(strtolower($method), $callable, true),
        ));

        if ($notCallable !== []) {
            return ['word' => self::NOT_CALLABLE, 'says' => implode(', ', $notCallable)];
        }

        return ['word' => self::IN_FORCE, 'says' => sprintf(self::IS_FOR, $state['policy'], $plan->model)];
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

    private function sayPlan(PolicyPlan $plan, string $mode): void
    {
        $line = $this->lines->line($plan, $mode, $this->output->isVerbose());

        $this->say($line, $line['quiet']);
    }

    /**
     * One two-column line, with both columns as they are given: no tag in a
     * class name or in a message of PHP's is read as formatting.
     *
     * @param  array{left: string, right: string}  $line
     * @param  bool  $quiet  shown only to a run that asks for more
     */
    private function say(array $line, bool $quiet = false): void
    {
        if (! $quiet || $this->output->isVerbose()) {
            $this->apart = false;
        }

        $this->components->twoColumnDetail(
            OutputFormatter::escape($line['left']),
            OutputFormatter::escape($line['right']),
            $quiet ? OutputInterface::VERBOSITY_VERBOSE : OutputInterface::VERBOSITY_NORMAL,
        );
    }

    /**
     * The lines a run ends with, apart from the lines about the models.
     *
     * @param  list<string>  $lines
     */
    private function close(array $lines): void
    {
        if (! $this->apart) {
            $this->newLine();
        }

        foreach ($lines as $line) {
            $this->plain($line);
        }

        $this->newLine();
    }

    /**
     * A plain line, word for word, at the margin of the lines above it.
     */
    private function plain(string $text): void
    {
        $this->line(self::MARGIN.OutputFormatter::escape($text));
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
            $named[self::spelled((string) $model)] = $said;
        }

        return $named;
    }

    /**
     * A text of someone else's on one line.
     */
    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}

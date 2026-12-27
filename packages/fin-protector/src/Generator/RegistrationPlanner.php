<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\RegistrationState;
use FinityLabs\FinProtector\Files\FileWriter;
use FinityLabs\FinProtector\Files\PhpFile;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Auth\Access\Gate as LaravelGate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use ReflectionClass;
use ReflectionProperty;
use Throwable;

/**
 * Plans how a run brings its policies into force: which of them need a call
 * in the provider the generator writes, what that provider and the app's
 * provider list hold afterwards, what stands in the way, and which models
 * still wait once everything is written.
 *
 * A policy needs a call where its file is on disk after the run, Laravel
 * gave no policy for its model, and Laravel would not find the class by
 * name either. Whether Laravel gave one is what the policy plan carries:
 * the Gate is not asked a second time. A policy that is in force is never
 * registered over.
 *
 * The calls go to a provider of the generator's own and nowhere else: the
 * host's own provider is neither read nor named here. Lines are added only:
 * a call that is there is left as it is, and so is a call that registers
 * another policy for the model.
 *
 * It reads only. Whether a file is there is asked of the file, no policy
 * and no provider is loaded, and nothing is thrown.
 *
 * @phpstan-import-type ClassMap from PhpFile
 *
 * @phpstan-type Guess array{read: bool, callback: callable|null}
 * @phpstan-type ProviderSide array{lines: array<int, Registration>, exists: bool, source: string|null, result: string|null}
 * @phpstan-type EntrySide array{entry: RegistrationState|null, reason: string|null, source: string|null, result: string|null}
 */
final class RegistrationPlanner
{
    /**
     * The Gate's property that holds the host's own way of guessing a
     * policy's name. Laravel has no public way to read it. A test pins the
     * name on every Laravel the package runs on.
     */
    public const GUESS = 'guessPolicyNamesUsingCallback';

    private const FACADE = 'Illuminate\\Support\\Facades\\Gate';

    /**
     * The facade's short name, which is Laravel's global alias for it too.
     */
    private const SHORT = 'Gate';

    private const NO_NAMESPACE = 'the app\'s root namespace could not be read';

    private const GUESS_NOT_READ = 'the host\'s policy guess could not be read';

    private const GUESS_NOT_ASKED = 'the host\'s policy guess could not be asked about %s: %s';

    private const FILE_NOT_READ = '%s cannot be read';

    private const RESULT_DOES_NOT_PARSE = 'the result does not parse: %s';

    public function __construct(
        private readonly HostLayout $layout,
        private readonly PolicyTargets $targets,
        private readonly PolicyProbe $probe,
        private readonly FileWriter $writer,
        private readonly ProviderText $text,
    ) {}

    /**
     * The registration for the policy plans of one run, as they stand
     * before they are applied or after.
     *
     * A reason the token editor gives is held with the file it is about as
     * its subject. A reason the writer gives is held in the writer's words.
     *
     * @param  list<PolicyPlan>  $plans
     */
    public function plan(array $plans): RegistrationPlan
    {
        $class = $this->layout->providerClass();
        $file = $this->layout->providerFile();

        $onDisk = [];
        $lines = [];
        $unread = [];
        $asides = [];
        $asidesByModel = [];
        $guess = null;

        foreach ($plans as $plan) {
            if (! $this->hasFileOnDisk($plan)) {
                continue;
            }

            $model = self::declared($plan->model);
            $policy = ltrim((string) $plan->policy, '\\');
            $index = count($onDisk);
            $onDisk[] = ['model' => $plan->model, 'policy' => $policy];

            if ($this->isPackageModel($plan, $model)) {
                $lines[$index] = new Registration($model, $policy, RegistrationState::Due);

                continue;
            }

            if ($guess === null) {
                $guess = $this->guess();

                if (! $guess['read']) {
                    $asides[] = self::GUESS_NOT_READ;
                }
            }

            $said = count($asides);
            $needed = $this->appModelNeedsCall($model, $policy, $guess, $asides);

            // What a model's own line says for a run that asks for more: the guess was not read, which is about every app model that needed it, or it could not be asked about this model.
            $about = $guess['read'] ? array_slice($asides, $said) : [self::GUESS_NOT_READ];

            if ($about !== []) {
                $asidesByModel[$plan->model] = array_map(static fn (string $aside): string => Text::oneLine($aside), $about);
            }

            if ($needed === true) {
                $lines[$index] = new Registration($model, $policy, RegistrationState::Due);
            } elseif ($needed === null) {
                $unread[] = $plan->model;
            }
        }

        $provider = $this->provider($lines, $class, $file);
        $lines = $provider['lines'];
        $entry = $this->entry($lines, $class);

        return new RegistrationPlan(
            registrations: array_values($lines),
            providerClass: $class,
            providerFile: $file,
            providerExists: $provider['exists'],
            providerSource: $provider['source'],
            providerResult: $provider['result'],
            listFile: $this->listFile(),
            entry: $entry['entry'],
            entryReason: $entry['reason'],
            listSource: $entry['source'],
            listResult: $entry['result'],
            waiting: $this->waiting($onDisk, $lines, $entry['entry'], $class),
            unread: $unread,
            asides: $asides,
            asidesByModel: $asidesByModel,
        );
    }

    /**
     * Whether the plan's policy has a file on disk once the policy plans
     * are applied, and Laravel gave no policy for the model: the plan
     * writes the file, or the file is there. A skipped plan that carries
     * its file is an add that was refused or could not be written, and its
     * policy is registered as it is.
     */
    private function hasFileOnDisk(PolicyPlan $plan): bool
    {
        if ($plan->gave !== null || $plan->policy === null || $plan->file === null) {
            return false;
        }

        if ($plan->writes()) {
            return true;
        }

        // A skipped plan that still holds a new file's methods was a new file that could not be written: what stands at its place now is not a file the run read.
        if ($plan->action === PlanAction::Skip && $plan->source === null && $plan->add !== []) {
            return false;
        }

        clearstatcache(true, $plan->file);

        return is_file($plan->file);
    }

    /**
     * A package's model: its policy is in the app, under a folder no naming
     * rule reaches, so it always needs a call.
     */
    private function isPackageModel(PolicyPlan $plan, string $model): bool
    {
        if ($plan->package !== null) {
            return true;
        }

        try {
            return $this->targets->for($model)->package !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether an app model's policy needs a call. With no host guess,
     * Laravel's own rule decides: it finds the class at the model's target
     * and nowhere else. With a host guess, the names the guess gives for
     * the model decide.
     *
     * Where the guess could not be read, or throws for the model, a policy
     * that is not at the target gets its call: the Gate gave nothing for
     * the model, so nothing finds that class. A policy at the target gets
     * none, and the answer is null: whether the guess finds it there is
     * not known.
     *
     * @param  Guess  $guess
     * @param  list<string>  $asides
     */
    private function appModelNeedsCall(string $model, string $policy, array $guess, array &$asides): ?bool
    {
        try {
            $target = $this->targets->for($model)->class;
        } catch (Throwable) {
            $target = null;
        }

        $atTarget = $target !== null && self::same($target, $policy);

        if (! $guess['read']) {
            return $atTarget ? null : true;
        }

        if ($guess['callback'] === null) {
            return ! $atTarget;
        }

        try {
            $names = Arr::wrap(($guess['callback'])($model));
        } catch (Throwable $thrown) {
            $asides[] = sprintf(self::GUESS_NOT_ASKED, $model, $thrown->getMessage());

            return $atTarget ? null : true;
        }

        foreach ($names as $name) {
            if (is_string($name) && self::same($name, $policy)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The host's own way of guessing a policy's name, read from the Gate
     * once per run. A Gate of another class, a property that is not there
     * and a value that cannot be called all mean "not read".
     *
     * @return Guess
     */
    private function guess(): array
    {
        $unread = ['read' => false, 'callback' => null];

        try {
            $gate = Gate::getFacadeRoot();

            if (! $gate instanceof LaravelGate) {
                return $unread;
            }

            $callback = (new ReflectionProperty(LaravelGate::class, self::GUESS))->getValue($gate);
        } catch (Throwable) {
            return $unread;
        }

        if ($callback !== null && ! is_callable($callback)) {
            return $unread;
        }

        return ['read' => true, 'callback' => $callback];
    }

    /**
     * The provider's side of the plan: which lines are there already, and
     * the content that holds every line that is due.
     *
     * A call for the model with the same policy is there. A call for the
     * model with another policy is left alone, and the line names that
     * class. A call that cannot be followed is passed over. Where a due
     * line cannot be written, every due line is blocked with the reason and
     * no content is planned.
     *
     * @param  array<int, Registration>  $lines
     *
     * @return ProviderSide
     */
    private function provider(array $lines, ?string $class, ?string $file): array
    {
        if ($file !== null) {
            clearstatcache(true, $file);
        }

        $exists = $file !== null && is_file($file);
        $source = null;
        $php = null;
        $map = null;
        $problem = null;
        $name = $file === null ? '' : $this->layout->relative($file);

        if ($lines === []) {
            return ['lines' => $lines, 'exists' => $exists, 'source' => null, 'result' => null];
        }

        if ($class === null || $file === null) {
            $problem = self::NO_NAMESPACE;
        } elseif ($exists) {
            $read = @file_get_contents($file);

            if ($read === false) {
                $problem = sprintf(self::FILE_NOT_READ, $name);
            } else {
                $source = $read;
                $opened = PhpFile::read($source);

                if (is_string($opened)) {
                    $problem = $name.' '.$opened;
                } else {
                    $php = $opened;
                    $found = $php->find($class);

                    if (is_string($found)) {
                        $problem = $name.': '.$found;
                    } else {
                        $map = $found;
                    }
                }
            }
        }

        if ($php !== null && $map !== null) {
            $lines = $this->seenIn($php, $map, $lines);
        }

        $due = array_filter($lines, static fn (Registration $line): bool => $line->state === RegistrationState::Due);
        $result = null;

        if ($due !== []) {
            $reason = $problem ?? $this->writer->refusalFor((string) $file);

            if ($reason === null && $php !== null && $map !== null) {
                [$result, $reason] = $this->added($php, $map, array_values($due), $name);
            } elseif ($reason === null) {
                $result = $this->text->newFile((string) $class, array_values($due));
                $unparsed = PhpFile::parses($result);

                if ($unparsed !== null) {
                    $reason = sprintf(self::RESULT_DOES_NOT_PARSE, $unparsed);
                }
            }

            if ($reason !== null) {
                $result = null;

                foreach ($due as $index => $line) {
                    $lines[$index] = $line->with(state: RegistrationState::Blocked, reason: $reason);
                }
            }
        }

        return ['lines' => $lines, 'exists' => $exists, 'source' => $source, 'result' => $result];
    }

    /**
     * The lines as the provider's own calls leave them: there, where the
     * class registers the same policy for the model; another, with the
     * class it names, where it registers another one.
     *
     * The model is compared as the Gate compares it, as an exact string: a
     * call that writes the model in another case registers nothing for it,
     * so the run's own call is still due. The policy is compared as PHP
     * compares classes, without regard to case.
     *
     * @param  ClassMap  $map  as find() gave it
     * @param  array<int, Registration>  $lines
     *
     * @return array<int, Registration>
     */
    private function seenIn(PhpFile $php, array $map, array $lines): array
    {
        $registered = [];

        foreach ($php->staticCalls($map, [self::FACADE, self::SHORT], 'policy') as $call) {
            if ($call['read'] && count($call['classes']) === 2) {
                $registered[ltrim($call['classes'][0], '\\')][] = ltrim($call['classes'][1], '\\');
            }
        }

        foreach ($lines as $index => $line) {
            $policies = $registered[$line->model] ?? [];

            if ($policies === []) {
                continue;
            }

            $same = array_filter($policies, static fn (string $policy): bool => self::same($policy, $line->policy));

            $lines[$index] = $same === []
                ? $line->with(state: RegistrationState::Another, named: $policies[count($policies) - 1])
                : $line->with(state: RegistrationState::There);
        }

        return $lines;
    }

    /**
     * The provider's file with every due call at the end of boot(), under
     * the file's own name for the facade. A file that has no name for it
     * gets the facade's use line, or the facade's full name where its short
     * name already stands for something else in the file.
     *
     * @param  ClassMap  $map  as find() gave it
     * @param  list<Registration>  $due
     *
     * @return array{0: string|null, 1: string|null} the content, or the reason there is none
     */
    private function added(PhpFile $php, array $map, array $due, string $name): array
    {
        $gate = $php->nameFor($map['namespace'], self::FACADE);

        if ($gate === null && $php->isFree($map['namespace'], self::SHORT)) {
            $php->addImport($map['namespace'], self::FACADE);

            $gate = self::SHORT;
        }

        $gate ??= '\\'.self::FACADE;

        foreach ($due as $line) {
            $refused = $php->addStatement($map, 'boot', $this->text->call($line, $gate));

            if ($refused !== null) {
                return [null, $name.': '.$refused];
            }
        }

        $result = $php->result();
        $unparsed = PhpFile::parses($result);

        return $unparsed === null ? [$result, null] : [null, sprintf(self::RESULT_DOES_NOT_PARSE, $unparsed)];
    }

    /**
     * The entry's side of the plan. An entry is asked for only where a call
     * is due or is there: a provider this run puts nothing into and that
     * holds no call of the run's own gets none.
     *
     * Where the application has the provider loaded, the entry is there,
     * whatever the list says and whether there is one, and the list is not
     * read.
     *
     * @param  array<int, Registration>  $lines
     *
     * @return EntrySide
     */
    private function entry(array $lines, ?string $class): array
    {
        $wanted = array_filter($lines, static fn (Registration $line): bool => in_array($line->state, [RegistrationState::Due, RegistrationState::There], true));

        if ($wanted === [] || $class === null) {
            return ['entry' => null, 'reason' => null, 'source' => null, 'result' => null];
        }

        if ($this->layout->loads($class)) {
            return ['entry' => RegistrationState::There, 'reason' => null, 'source' => null, 'result' => null];
        }

        $file = $this->listFile();

        if ($file === null) {
            return self::blockedEntry(RegistrationPlan::NO_LIST, null);
        }

        $name = $this->layout->relative($file);
        $source = @file_get_contents($file);

        if ($source === false) {
            return self::blockedEntry(sprintf(self::FILE_NOT_READ, $name), null);
        }

        $php = PhpFile::read($source);

        if (is_string($php)) {
            return self::blockedEntry($name.' '.$php, $source);
        }

        $listed = $php->returnedList();

        if (is_string($listed)) {
            return self::blockedEntry($name.' '.$listed, $source);
        }

        foreach ($listed as $provider) {
            if (self::same($provider, $class)) {
                return ['entry' => RegistrationState::There, 'reason' => null, 'source' => $source, 'result' => null];
            }
        }

        $refused = $this->writer->refusalFor($file);

        if ($refused !== null) {
            return self::blockedEntry($refused, $source);
        }

        $refused = $php->addToList($class);

        if ($refused !== null) {
            return self::blockedEntry($name.' '.$refused, $source);
        }

        $result = $php->result();
        $unparsed = PhpFile::parses($result);

        if ($unparsed !== null) {
            return self::blockedEntry(sprintf(self::RESULT_DOES_NOT_PARSE, $unparsed), $source);
        }

        return ['entry' => RegistrationState::Due, 'reason' => null, 'source' => $source, 'result' => $result];
    }

    /**
     * Who waits once everything is written, and for what, from what is
     * known beforehand.
     *
     * A model whose policy class no class map holds under an authoritative
     * loader waits for the class map, with a call or without one. A model
     * whose call is written or there, in a provider that is listed or gets
     * listed, waits for the class map where no map holds the provider's
     * class, and for the config where a cached config does not list the
     * provider. A provider the application has loaded holds nobody back. A
     * model whose call or entry is blocked does not wait for the provider:
     * nothing is written for it.
     *
     * @param  list<array{model: string, policy: string}>  $onDisk
     * @param  array<int, Registration>  $lines
     *
     * @return array<string, list<string>>
     */
    private function waiting(array $onDisk, array $lines, ?RegistrationState $entry, ?string $class): array
    {
        $listed = $entry === RegistrationState::Due || $entry === RegistrationState::There;
        $held = $class !== null && $listed && ! $this->layout->loads($class);
        $waiting = [];

        foreach ($onDisk as $index => $item) {
            $line = $lines[$index] ?? null;
            $throughProvider = $class !== null && $held && $line !== null && in_array($line->state, [RegistrationState::Due, RegistrationState::There], true);
            $phrases = [];

            if ($this->probe->classmapLacks($item['policy']) || ($throughProvider && $this->probe->classmapLacks($class))) {
                $phrases[] = RegistrationPlan::WAITS_FOR_CLASS_MAP;
            }

            if ($throughProvider && $this->layout->configHides($class)) {
                $phrases[] = RegistrationPlan::WAITS_FOR_CONFIG;
            }

            if ($phrases !== []) {
                $waiting[$item['model']] = $phrases;
            }
        }

        return $waiting;
    }

    /**
     * The app's provider list, where the layout names one and the file is
     * there.
     */
    private function listFile(): ?string
    {
        $file = $this->layout->providersPath;

        if ($file === null) {
            return null;
        }

        clearstatcache(true, $file);

        return is_file($file) ? $file : null;
    }

    /**
     * @return EntrySide
     */
    private static function blockedEntry(string $reason, ?string $source): array
    {
        return ['entry' => RegistrationState::Blocked, 'reason' => $reason, 'source' => $source, 'result' => null];
    }

    /**
     * The model's name as its class is declared. The Gate matches a name as
     * an exact string, and a config can write a class in any case.
     */
    private static function declared(string $model): string
    {
        try {
            return class_exists($model) ? (new ReflectionClass($model))->getName() : ltrim($model, '\\');
        } catch (Throwable) {
            return ltrim($model, '\\');
        }
    }

    /**
     * Whether two class names are one class to PHP: without regard to case
     * and to a leading backslash.
     */
    private static function same(string $one, string $other): bool
    {
        return strcasecmp(ltrim($one, '\\'), ltrim($other, '\\')) === 0;
    }
}

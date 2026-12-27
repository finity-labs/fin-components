<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\MethodShape;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\PolicyGap;
use FinityLabs\FinProtector\Enums\PolicyOwnership;
use FinityLabs\FinProtector\Files\PhpFile;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Policies\RolePolicy;
use FinityLabs\FinProtector\Registry\KeyBuilder;
use FinityLabs\FinProtector\Registry\PackageLocator;
use FinityLabs\FinProtector\Registry\PanelContext;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use ParseError;
use ReflectionClass;
use ReflectionMethod;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Turns the registry, what Laravel has in force and the files on disk into
 * one plan per model: what a run would do, and why.
 *
 * It reads only. A dry run prints the plans and a real run applies them, so
 * the two cannot differ. Whatever a host's code throws while it is asked
 * ends as that model's skipped plan with the message, and nothing is thrown
 * from here.
 *
 * Laravel is asked for each model's policy once, for every resource model,
 * also where the run is narrowed to some of them: one model alone cannot
 * show that its policy also answers another.
 *
 * A policy class is never loaded here. A class Laravel gave is loaded
 * already, so what it inherits can be asked. A policy file that is on disk
 * and not in force is read as text alone: what such a class inherits is
 * known only where it extends nothing and uses no trait but Laravel's own
 * for policies, whose methods are fixed. A policy the run does not edit is
 * read as text too, for the shape of a method that does not name its key, a
 * package's under vendor among them, and nothing is written there.
 *
 * Every plan carries what the planner knows as values beside its sentences:
 * the facts, which say what is there before the run.
 *
 * @phpstan-import-type ClassMap from PhpFile
 *
 * @phpstan-type Subject array{model: string, entries: list<EntityEntry>, target: PolicyTarget, policy: string|null, wanted: array<string, string>, abilities: array<string, string>, declared: list<string>, refused: list<string>, keys: array<string, list<string>>, noMethod: array<string, string>, facts: PolicyFacts}
 * @phpstan-type Given array{targets: array<string, PolicyTarget>, policies: array<string, string|null>, broken: array<string, string>, unmade: array<string, array{notMade: string, gone: bool, file: string|null}>, ownerships: array<string, PolicyOwnership>, unread: string|null}
 * @phpstan-type Reading array{missing: list<string>, notPublic: list<string>, notNaming: array<string, string>, hasBefore: bool}
 * @phpstan-type Opened array{code: string|null, php: PhpFile|null, map: ClassMap|null, problem: string|null, holdsNoClass: bool}
 * @phpstan-type FreshNames array{userClass: string, user: string, userImport: bool, model: string, modelImport: bool, aside: string|null}
 * @phpstan-type Forcing array{replace: array<string, string>, old: array<string, string>, refused: list<string>, notes: list<string>, names: FreshNames}
 */
final class PolicyPlanner
{
    /**
     * The sentences of a plan, each in one place. The command prints them as
     * they stand here.
     */
    private const DOES_NOT_NAME = '%s does not name %s';

    private const FOR_NO_ABILITY = '%s is for an ability no resource declares';

    private const NOT_PUBLIC = '%s is not public, so Laravel cannot call it';

    private const SEVERAL_KEYS = '%s has %s keys (%s): no method';

    private const NO_METHOD_NAME = '%s cannot be a method name';

    private const NO_KEY = '%s has no key';

    private const IN_A_PACKAGE = 'policy %s is in a package (%s) and is not edited';

    private const LACKS = 'it lacks %s';

    private const A_PARENTS = 'answered by %s, the policy of %s';

    private const A_NAMESAKES = 'until now %s, the policy of %s, answered';

    private const WOULD_SIT_AT = 'its policy would normally sit at %s';

    private const ANSWERS_FOR_MORE = '%s answers for more than this model and is not edited';

    private const UNPLACED = '%s is in force for this model under a name the run does not expect, and is not edited';

    private const STAYS_OPEN = 'no ability is declared, so no policy is written and the resource stays open';

    private const SHIPPED_ROLE_POLICY = 'the shipped role policy decides (registerRolePolicy)';

    private const HOST_ROLE_POLICY = 'registerRolePolicy() is on, and %s is in force';

    private const NOT_IN_FORCE = 'not in force: Laravel gives no policy for %s';

    private const ANOTHER_IN_FORCE = 'not in force: Laravel gives %s for %s';

    private const NOT_READ_WHOLE = '%s is not in force and extends a class or uses a trait, so what it inherits cannot be read: nothing is added';

    private const ONE_FILE = '%d models would write %s';

    private const NOT_SEEN_FROM_THE_CONSOLE = 'a policy that only a panel registers is not seen from the console';

    private const LEFT_BEHIND = '%s looks like this model\'s policy from before a move';

    private const SEVERAL_TAKE = '%s each take this model, so none is registered: register the one you want with Gate::policy()';

    private const HAS_BEFORE = 'it has a before() method, which may answer first';

    private const NO_MODEL = 'its model class does not exist';

    private const NOT_MADE = 'its policy could not be made: %s';

    private const NOT_PLANNED = 'could not be planned: %s';

    private const HOLDS_NO_CLASS = '%s is there and holds no class %s';

    private const FILE_NOT_READ = '%s cannot be read';

    private const FILE_OF_CLASS_NOT_READ = 'the file of %s cannot be read';

    private const RESULT_DOES_NOT_PARSE = 'the result does not parse: %s';

    private const OVERRIDES = '%s overrides %s::%s and is not replaced';

    private const NOT_LOADED = '%s is not replaced: %s extends or implements another class and is not loaded';

    private const INHERITED = '%s %s inherited and not replaced';

    private const GENERATED_ALREADY = 'its methods are the generated ones already';

    private const NOTHING_TO_REPLACE = 'nothing to replace';

    /**
     * Laravel's attribute that names a model's policy, read by this name.
     */
    private const USE_POLICY = 'Illuminate\\Database\\Eloquent\\Attributes\\UsePolicy';

    /**
     * Laravel's own trait for policies, read by this name. A class that is
     * not loaded and uses this trait alone can still be read whole: what
     * the trait brings is fixed.
     */
    private const LARAVELS_TRAIT = 'Illuminate\\Auth\\Access\\HandlesAuthorization';

    /**
     * The methods that trait brings, by name in lower case, each with
     * whether it is public, so that Laravel can call it: allow and deny are
     * protected, denyWithStatus and denyAsNotFound are public.
     */
    private const LARAVELS_TRAIT_METHODS = ['allow' => false, 'deny' => false, 'denywithstatus' => true, 'denyasnotfound' => true];

    private ?BuildsPermissionKeys $builder = null;

    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly PolicyTargets $targets,
        private readonly PolicyOwner $owner,
        private readonly PolicyText $text,
        private readonly UserType $userType,
        private readonly PackageLocator $packages,
        private readonly HostLayout $layout,
        private readonly Container $container,
        private readonly PanelContext $context,
    ) {}

    /**
     * @return array<class-string, list<EntityEntry>> every resource model, with its entries on every panel, in the registry's order
     */
    public function models(): array
    {
        $models = [];

        foreach ($this->registry->entities() as $entry) {
            if ($entry->entity->type === EntityType::Resource && $entry->entity->model !== null) {
                $models[$entry->entity->model][] = $entry;
            }
        }

        return $models;
    }

    /**
     * Whether a plan's note is the one about a policy that only a panel
     * registers, which a package's model with no policy carries.
     */
    public static function isAboutTheConsole(string $note): bool
    {
        return $note === self::NOT_SEEN_FROM_THE_CONSOLE;
    }

    /**
     * Whether a model was skipped because Laravel has a policy for it that
     * could not be made: its class is gone, its file does not parse, or its
     * constructor throws. Read from the plan's facts, and never from its
     * sentence. Not said of the role model while a panel registers the
     * shipped role policy: a run says of that model that the shipped policy
     * decides.
     */
    public static function couldNotBeMade(PolicyPlan $plan): bool
    {
        return $plan->facts?->notMade !== null && ! $plan->facts->isRoleModel;
    }

    /**
     * One plan per model, in the registry's order, then one skipped plan per
     * resource whose model class does not exist. Each model's plan carries
     * the class Laravel gave for the model, or null.
     *
     * The plans are made for every model and narrowed afterwards, so a name
     * cannot hide a second model that would write the same file. A name is
     * a model's class, or a resource's class where its model does not
     * exist, without regard to case.
     *
     * For a model named in $force, the declared methods written in its
     * policy's own file are replaced by the generated ones, but for a
     * method that already is the generated one. A model that is not named
     * there is planned as in any run.
     *
     * @param  list<class-string>|null  $models  null for every model
     * @param  list<class-string>  $force  the models a forced run names; an ordinary run hands over none
     *
     * @return list<PolicyPlan>
     */
    public function plan(?array $models = null, array $force = []): array
    {
        $all = $this->models();
        $given = $this->whatLaravelGives(array_keys($all));
        $forced = self::named($force);
        $plans = [];

        foreach ($all as $model => $entries) {
            // What the Gate was asked once, before any plan: every plan carries it, so nobody asks a second time.
            $gave = $given['policies'][$model] ?? null;

            try {
                $plans[] = $this->planOf((string) $model, $entries, $given, in_array(strtolower(ltrim((string) $model, '\\')), $forced, true))->with(gave: $gave);
            } catch (Throwable $thrown) {
                $reason = sprintf(self::NOT_PLANNED, $thrown->getMessage());

                // What threw may be the reading of the abilities itself, so the facts hold none.
                $plans[] = new PolicyPlan((string) $model, PlanAction::Skip, refused: [$reason], gave: $gave, facts: $this->unplannedFacts((string) $model, $given, $reason));
            }
        }

        return $this->asked([...$this->oneFileEach($plans), ...$this->resourcesWithoutModel()], $models);
    }

    /**
     * Every model, before any plan: where its policy goes, the class Laravel
     * gives for it, asked once, and whose policy that is among all of them.
     * A model whose policy cannot be made is left out of the comparison and
     * carries the reason, the message alone, and whether its class is gone.
     *
     * @param  list<string>  $models
     *
     * @return Given
     */
    private function whatLaravelGives(array $models): array
    {
        $targets = [];
        $policies = [];
        $broken = [];
        $unmade = [];

        foreach ($models as $model) {
            try {
                $targets[$model] = $this->targets->for($model);
            } catch (Throwable $thrown) {
                $broken[$model] = sprintf(self::NOT_PLANNED, $thrown->getMessage());

                continue;
            }

            try {
                $policy = Gate::getPolicyFor($model);
            } catch (Throwable $thrown) {
                $broken[$model] = sprintf(self::NOT_MADE, $thrown->getMessage());
                $unmade[$model] = ['notMade' => Text::oneLine($thrown->getMessage()), 'gone' => self::isGone($model), 'file' => $thrown instanceof ParseError ? $thrown->getFile() : null];

                continue;
            }

            $policies[$model] = is_object($policy) ? $policy::class : null;
        }

        $ownerships = [];
        $unread = null;

        try {
            $ownerships = $this->owner->among($policies, $targets);
        } catch (Throwable $thrown) {
            $unread = sprintf(self::NOT_PLANNED, $thrown->getMessage());
        }

        return ['targets' => $targets, 'policies' => $policies, 'broken' => $broken, 'unmade' => $unmade, 'ownerships' => $ownerships, 'unread' => $unread];
    }

    /**
     * One model's plan: the role model first, then a model Laravel could not
     * be asked about, then by whose policy answers.
     *
     * @param  list<EntityEntry>  $entries
     * @param  Given  $given
     * @param  bool  $forced  whether a forced run names the model: read only where the plan reaches a class of the app
     */
    private function planOf(string $model, array $entries, array $given, bool $forced): PolicyPlan
    {
        $policy = $given['policies'][$model] ?? null;
        $unmade = $given['unmade'][$model] ?? null;
        $abilities = $this->abilitiesOf($entries);
        $isRoleModel = $this->isRoleModelUnderTheShippedPolicy($model);
        $unplanned = $given['broken'][$model] ?? $given['unread'];
        $ownership = $given['ownerships'][$model] ?? PolicyOwnership::Shared;

        $facts = match (true) {
            $isRoleModel => new PolicyFacts(policy: $policy, policyFile: self::fileOf($policy) ?? $unmade['file'] ?? null, gone: $unmade['gone'] ?? false, notMade: $unmade['notMade'] ?? null, isRoleModel: true),
            $unmade !== null => new PolicyFacts(policyFile: $unmade['file'], gone: $unmade['gone'], notMade: $unmade['notMade']),
            $unplanned !== null => $this->unplannedFacts($model, $given, $unplanned),
            default => new PolicyFacts(ownership: $ownership, policy: $policy, policyFile: self::fileOf($policy)),
        };

        $subject = [
            'model' => $model,
            'entries' => $entries,
            'target' => $given['targets'][$model] ?? new PolicyTarget(null, null, null),
            'policy' => $policy,
            ...$abilities,
            'facts' => $facts->with(abilities: $abilities['keys'], noMethod: $abilities['noMethod']),
        ];

        if ($isRoleModel) {
            return $this->roleModelPlan($subject);
        }

        if ($unplanned !== null) {
            return $this->skipped($subject, $unplanned);
        }

        return match ($ownership) {
            PolicyOwnership::None => $this->atTheTarget($subject, null, $forced),
            PolicyOwnership::Namesake => $this->atTheTarget($subject, $subject['policy'], $forced),
            PolicyOwnership::Own => $this->inForce($subject, false, $forced),
            PolicyOwnership::StillAnswering => $this->inForce($subject, true, $forced),
            PolicyOwnership::Parent => $this->reported($subject, sprintf(self::A_PARENTS, (string) $subject['policy'], $this->parentAnsweredFor($model, (string) $subject['policy'])), false),
            PolicyOwnership::Shared => $this->reported($subject, sprintf(self::ANSWERS_FOR_MORE, (string) $subject['policy']), false),
            PolicyOwnership::Unplaced => $this->reported($subject, sprintf(self::UNPLACED, (string) $subject['policy']), false),
        };
    }

    /**
     * The facts of a model that could not be planned, but for its abilities.
     * Where a policy answers, it is named with the reason nothing is known
     * of its methods. Where Laravel was asked and gave none, that is known.
     * Where Laravel was not asked or could not say, only the reason is.
     *
     * @param  Given  $given
     */
    private function unplannedFacts(string $model, array $given, string $reason): PolicyFacts
    {
        if (! array_key_exists($model, $given['policies'])) {
            return new PolicyFacts(notRead: $reason);
        }

        $policy = $given['policies'][$model];

        return $policy === null
            ? new PolicyFacts(ownership: PolicyOwnership::None)
            : new PolicyFacts(policy: $policy, policyFile: self::fileOf($policy), notRead: $reason);
    }

    /**
     * The model's abilities: the union over its entries, first entry first,
     * each with the method Laravel calls for it. An ability with more than
     * one key, with no key, or with a name that cannot be a method gets no
     * method and a sentence that says why. Two abilities whose method names
     * differ only by case would be one method to PHP, so neither gets one.
     *
     * @param  list<EntityEntry>  $entries
     *
     * @return array{wanted: array<string, string>, abilities: array<string, string>, declared: list<string>, refused: list<string>, keys: array<string, list<string>>, noMethod: array<string, string>} wanted is method name => key, abilities is method name => ability, declared is every declared ability's method name in lower case, keys is every ability's keys, under its method's name or under its own where it gets no method, and noMethod is ability => why it gets none
     */
    private function abilitiesOf(array $entries): array
    {
        $keys = [];

        foreach ($entries as $entry) {
            foreach ($entry->entity->abilities as $ability) {
                // The registry leaves a name made only of digits out too: it is no ability.
                if (Text::isNumber($ability)) {
                    continue;
                }

                $keys[$ability] ??= [];

                $key = $entry->keys[$ability] ?? null;

                if ($key !== null && ! in_array($key, $keys[$ability], true)) {
                    $keys[$ability][] = $key;
                }
            }
        }

        $names = [];
        $taken = [];

        foreach (array_keys($keys) as $ability) {
            $name = $this->text->methodName((string) $ability);
            $names[$ability] = $name;

            if ($name !== null) {
                $taken[strtolower($name)] = ($taken[strtolower($name)] ?? 0) + 1;
            }
        }

        $wanted = [];
        $abilities = [];
        $refused = [];
        $known = [];
        $noMethod = [];

        foreach ($keys as $ability => $found) {
            $ability = (string) $ability;
            $name = $names[$ability];

            if (count($found) > 1) {
                $refused[] = sprintf(self::SEVERAL_KEYS, $ability, count($found) === 2 ? 'two' : (string) count($found), implode(', ', $found));
                $noMethod[$ability] = 'several-keys';
            } elseif ($found === []) {
                $refused[] = sprintf(self::NO_KEY, $ability);
                $noMethod[$ability] = 'no-key';
            } elseif ($name === null || $taken[strtolower($name)] > 1) {
                $refused[] = sprintf(self::NO_METHOD_NAME, $ability);
                $noMethod[$ability] = 'no-method-name';
            } else {
                $wanted[$name] = $found[0];
                $abilities[$name] = $ability;
                $known[$name] = $found;

                continue;
            }

            $known[$ability] = $found;
        }

        return [
            'wanted' => $wanted,
            'abilities' => $abilities,
            'declared' => array_map('strval', array_keys($taken)),
            'refused' => $refused,
            'keys' => $known,
            'noMethod' => $noMethod,
        ];
    }

    /**
     * Whether the model is the role model while some panel's plugin puts
     * the shipped role policy on it. The option is read from the panels'
     * plugins, never from what Laravel has in force: a console process
     * boots no panel, so the shipped policy is not registered there.
     */
    private function isRoleModelUnderTheShippedPolicy(string $model): bool
    {
        try {
            $role = $this->container->make(PermissionRegistrar::class)->getRoleClass();

            if (strcasecmp(ltrim($role, '\\'), ltrim($model, '\\')) !== 0) {
                return false;
            }

            foreach (Filament::getPanels() as $panel) {
                if (FinProtectorPlugin::on($panel)?->registersRolePolicy() === true) {
                    return true;
                }
            }
        } catch (Throwable) {
            // A role class or a panel that cannot be read: the model is planned like any other.
        }

        return false;
    }

    /**
     * The role model while the shipped role policy is registered: always
     * skipped. With a policy of the host's own in force, the plan names it
     * and the declared methods it lacks. Nothing is planned into its file.
     * What its methods do is read for the plan's facts alone: no line of a
     * run says it. The package's own role policy, which a booted panel puts
     * there, asks through a helper, so nothing is read of its methods.
     *
     * @param  Subject  $subject
     */
    private function roleModelPlan(array $subject): PolicyPlan
    {
        $policy = $subject['policy'];

        if ($policy === null) {
            return new PolicyPlan($subject['model'], PlanAction::Skip, notes: [self::SHIPPED_ROLE_POLICY], package: $subject['target']->package, facts: $subject['facts']);
        }

        $lacks = array_values(array_filter(
            array_map('strval', array_keys($subject['wanted'])),
            static fn (string $name): bool => ! (class_exists($policy, false) && method_exists($policy, $name)),
        ));

        $facts = $subject['facts']->with(missing: $lacks);

        if (! self::same($policy, RolePolicy::class)) {
            $reading = $this->reading($subject, $policy, null, null);
            $facts = $facts->with(notPublic: $reading['notPublic'], notNaming: $this->shapesInFileOf($policy, $reading['notNaming']), hasBefore: $reading['hasBefore']);
        }

        return new PolicyPlan(
            $subject['model'],
            PlanAction::Skip,
            policy: $policy,
            notes: [sprintf(self::HOST_ROLE_POLICY, $policy), ...($lacks === [] ? [] : [sprintf(self::LACKS, implode(', ', $lacks))])],
            package: $subject['target']->package,
            facts: $facts,
        );
    }

    /**
     * A model Laravel gives no policy of its own for: none at all, or a
     * namesake's. A file that is at the target already is a policy that is
     * written and not in force, and is added to or kept. The plan carries
     * that sentence on its own, apart from its notes: whether a run prints
     * it depends on what the run registers. Anything else there is left
     * alone. With no file there, a new policy is planned, unless no policy
     * answers at all and a file left behind for the model is its policy.
     *
     * A file left behind is looked for here and nowhere else: a file at the
     * target wins over it, so a run never turns from a policy it wrote to
     * an older one.
     *
     * @param  Subject  $subject
     * @param  string|null  $namesake  the other model's policy that answers, or null where none does
     */
    private function atTheTarget(array $subject, ?string $namesake, bool $forced): PolicyPlan
    {
        $target = $subject['target'];

        if ($namesake !== null) {
            $subject['facts'] = $subject['facts']->with(namesake: $this->answeredFor($subject['model'], $namesake));
        }

        if ($target->class === null || $target->file === null) {
            return $this->skipped($subject, (string) $target->reason);
        }

        if (! file_exists($target->file)) {
            return $namesake === null ? $this->leftOrCreated($subject, $forced) : $this->created($subject, $namesake, $forced);
        }

        $opened = $this->open($target->class, $target->file);

        if ($opened['holdsNoClass']) {
            return $this->skipped($subject, sprintf(self::HOLDS_NO_CLASS, $this->layout->relative($target->file), $target->class));
        }

        if ($opened['problem'] !== null) {
            return $this->skipped($subject, $opened['problem']);
        }

        $note = $namesake === null ? sprintf(self::NOT_IN_FORCE, $subject['model']) : sprintf(self::ANOTHER_IN_FORCE, $namesake, $subject['model']);

        return $this->addedTo($subject, $target->class, $target->file, $opened, [], $forced)->with(notInForce: $note);
    }

    /**
     * A model Laravel gives no policy for, with no file at its target. A
     * file left behind for the model may be its policy as an earlier
     * generator wrote it, which nothing registers any more. Every such file
     * is asked whose policy it is, not the first alone.
     *
     * Where exactly one takes the model, that file is the model's policy.
     * It is planned as the model's own policy that sits elsewhere: added to
     * in place, or kept. Nothing is planned at the target. The run
     * registers the class, so the plan says nothing about where the policy
     * would sit, and carries the sentence of a policy that is written and
     * not in force.
     *
     * Where none takes it, a new policy is planned with a warning that
     * names the first file. Where more than one takes it, nothing tells
     * which is the model's: a new policy is planned with a warning that
     * names each, and none of them is registered or touched.
     *
     * @param  Subject  $subject
     */
    private function leftOrCreated(array $subject, bool $forced): PolicyPlan
    {
        $model = $subject['model'];
        $files = $this->owner->leftBehindAll($model, $subject['target']);

        if ($files === []) {
            return $this->created($subject, null, $forced);
        }

        $taking = [];

        foreach ($files as $file) {
            $class = $this->owner->classLeftIn($file, $model);

            if ($class !== null && $this->owner->takes($file, $class, $model) === PolicyOwner::TAKES) {
                $taking[$file] = $class;
            }
        }

        if (count($taking) === 1) {
            $file = (string) array_key_first($taking);
            $class = $taking[$file];

            return $this->addedTo($subject, $class, $file, $this->open($class, $file), [], $forced)->with(notInForce: sprintf(self::NOT_IN_FORCE, $model));
        }

        $warning = $taking === []
            ? sprintf(self::LEFT_BEHIND, $this->layout->relative($files[0]))
            : sprintf(self::SEVERAL_TAKE, implode(', ', array_map(fn (string $file): string => $this->layout->relative($file), array_map('strval', array_keys($taking)))));

        $subject['facts'] = $subject['facts']->with(movedFrom: $taking === [] ? [$files[0]] : array_map('strval', array_keys($taking)));

        return $this->created($subject, null, $forced, [$warning]);
    }

    /**
     * A new policy at the target, with one method per ability. A forced
     * model with no policy gets it as in any run, and the plan says that
     * nothing was there to replace.
     *
     * A model with no ability that could have a method gets no file. Where
     * nothing was refused either and no policy answers for the model, the
     * plan is skipped with a note, so a run names it: nothing guards that
     * resource. Where a namesake's policy answers, that policy decides and
     * the plan is kept without a word.
     *
     * @param  Subject  $subject
     * @param  string|null  $namesake  the other model's policy that answered until now
     * @param  list<string>  $warnings  what the files left behind for the model gave to say
     */
    private function created(array $subject, ?string $namesake, bool $forced, array $warnings = []): PolicyPlan
    {
        $model = $subject['model'];
        $target = $subject['target'];
        $class = (string) $target->class;

        if ($subject['wanted'] === [] && $subject['refused'] === [] && $namesake === null) {
            return new PolicyPlan($model, PlanAction::Skip, notes: [self::STAYS_OPEN], package: $target->package, facts: $subject['facts']->with(staysOpen: true));
        }

        if ($subject['wanted'] === []) {
            return new PolicyPlan($model, $subject['refused'] === [] ? PlanAction::Keep : PlanAction::Skip, refused: $subject['refused'], package: $target->package, facts: $subject['facts']);
        }

        $type = $this->userType->for($this->panelsOf($subject['entries']));
        $keys = [];

        foreach ($subject['wanted'] as $name => $key) {
            $keys[$subject['abilities'][$name]] = $key;
        }

        $result = $this->text->newFile($class, $model, $type['class'], $keys);
        $unparsed = PhpFile::parses($result);

        if ($unparsed !== null) {
            return $this->skipped($subject, sprintf(self::RESULT_DOES_NOT_PARSE, $unparsed));
        }

        // The methods as the new file holds them: its names for the two classes are read back from it.
        $written = PhpFile::read($result);
        $namespace = self::namespaceOf($class);
        $userName = ($written instanceof PhpFile ? $written->nameFor($namespace, $type['class']) : null) ?? '\\'.ltrim($type['class'], '\\');
        $modelName = ($written instanceof PhpFile ? $written->nameFor($namespace, $model) : null) ?? '\\'.ltrim($model, '\\');
        $record = $this->text->recordVariable($model);
        $add = [];

        foreach ($subject['wanted'] as $name => $key) {
            $add[(string) $name] = $this->text->method($subject['abilities'][$name], $key, $userName, $modelName, $record);
        }

        $notes = [];

        if ($namesake !== null) {
            $notes[] = sprintf(self::A_NAMESAKES, $namesake, $subject['facts']->namesake ?? 'another model');
        }

        if ($target->package !== null) {
            $notes[] = self::NOT_SEEN_FROM_THE_CONSOLE;
        }

        if ($forced) {
            $notes[] = self::NOTHING_TO_REPLACE;
        }

        return new PolicyPlan(
            $model,
            PlanAction::Create,
            policy: $class,
            file: $target->file,
            add: $add,
            notes: $notes,
            warnings: $warnings,
            asides: $type['note'] === null ? [] : [$type['note']],
            refused: $subject['refused'],
            result: $result,
            package: $target->package,
            facts: $subject['facts'],
        );
    }

    /**
     * The model's own policy, as Laravel gives it: reported where it lives
     * in a package, else added to in the file PHP loaded it from.
     *
     * @param  Subject  $subject
     * @param  bool  $moved  the old policy of a moved model that still answers
     */
    private function inForce(array $subject, bool $moved, bool $forced): PolicyPlan
    {
        $class = (string) $subject['policy'];
        $package = $this->packages->locate($class)['package'];

        if ($package !== null) {
            return $this->reported($subject, sprintf(self::IN_A_PACKAGE, $class, $package), true);
        }

        try {
            $file = (new ReflectionClass($class))->getFileName();
        } catch (Throwable) {
            $file = false;
        }

        $file = is_string($file) && is_file($file) ? $file : null;
        $lead = $moved && $subject['target']->file !== null
            ? [sprintf(self::WOULD_SIT_AT, $this->layout->relative($subject['target']->file))]
            : [];

        return $this->addedTo($subject, $class, $file, $this->open($class, $file), $lead, $forced);
    }

    /**
     * A policy the run does not edit: one in a package, a parent's, one
     * that answers for more than this model, one that no rule can place.
     * The plan says what it lacks for this model, what Laravel cannot call
     * and what does not name its key. A loaded class says what it has, and
     * the registry has read what its methods name. The file is read as text
     * for one thing: what a method that does not name its key does instead.
     * Nothing is written there.
     *
     * @param  Subject  $subject
     * @param  string  $lead  the sentence that says why it is not edited
     * @param  bool  $keptWhereComplete  kept without a word where nothing is to report, else skipped in any case
     */
    private function reported(array $subject, string $lead, bool $keptWhereComplete): PolicyPlan
    {
        $class = (string) $subject['policy'];
        $reading = $this->reading($subject, $class, null, null);
        $found = [
            ...($reading['missing'] === [] ? [] : [sprintf(self::LACKS, implode(', ', $reading['missing']))]),
            ...$this->notesOf($reading),
        ];

        $kept = $keptWhereComplete && $found === [];

        return new PolicyPlan(
            $subject['model'],
            $kept ? PlanAction::Keep : PlanAction::Skip,
            policy: $class,
            // Nothing was due here, so what an ability cannot be is a report like the rest.
            notes: [...($kept ? [] : [$lead]), ...$found, ...$subject['refused']],
            asides: $reading['hasBefore'] ? [self::HAS_BEFORE] : [],
            package: $subject['target']->package,
            facts: $subject['facts']->with(
                missing: $reading['missing'],
                notPublic: $reading['notPublic'],
                notNaming: $this->shapesInFileOf($class, $reading['notNaming']),
                hasBefore: $reading['hasBefore'],
            ),
        );
    }

    /**
     * A class of the app to add to: the methods it lacks are planned into
     * its file, and what is there is reported on and left as it is.
     *
     * An added method is written as a fresh run writes it, whatever the
     * file's own methods say: the acting user is $authUser, typed by the
     * name freshNames() gives.
     *
     * For a forced model the declared methods the file writes itself are
     * replaced by the generated ones, in the same pass and under the same
     * names.
     *
     * @param  Subject  $subject
     * @param  string|null  $file  the class's file, or null where it has none
     * @param  Opened  $opened
     * @param  list<string>  $lead  what the plan says first: where the policy would sit
     */
    private function addedTo(array $subject, string $class, ?string $file, array $opened, array $lead, bool $forced): PolicyPlan
    {
        $model = $subject['model'];
        $package = $subject['target']->package;
        $php = $opened['php'];
        $map = $opened['map'];
        $code = $opened['code'];
        $reading = $this->reading($subject, $class, $php, $map);
        $asides = $reading['hasBefore'] ? [self::HAS_BEFORE] : [];
        $opens = $php !== null && $map !== null && $code !== null;

        // Every plan from here on carries these, whatever a forced run does: they say what is there before it.
        $facts = $subject['facts'] = $subject['facts']->with(
            editable: $opens,
            missing: $reading['missing'],
            notPublic: $reading['notPublic'],
            notNaming: self::shaped($reading['notNaming'], $php, $map),
            hasBefore: $reading['hasBefore'],
            // The reason is one only of a policy that answers: a written one that is not in force answers for nothing yet.
            notRead: $opens || $subject['policy'] === null ? null : $opened['problem'],
        );

        if ($php === null || $map === null || $code === null) {
            $notes = [...$lead, ...$this->notesOf($reading)];

            // A forced run has to read the file to know what it may replace, so it does not pass over one it cannot read.
            if ($reading['missing'] !== [] || $forced) {
                return $this->skipped($subject, (string) $opened['problem'], $class, $notes);
            }

            return new PolicyPlan($model, PlanAction::Keep, policy: $class, file: $file, notes: $notes, asides: $asides, refused: $subject['refused'], source: $code, package: $package, facts: $facts);
        }

        $stale = $this->methodsForNoAbility($subject, $php, $map);

        // This refusal comes before anything a forced run does, and stands as it is. It is about the add alone: the plan keeps the file, so a run can still register the policy.
        if ($reading['missing'] !== [] && $this->cannotBeReadWhole($class, $php, $map)) {
            return $this->skipped($subject, sprintf(self::NOT_READ_WHOLE, $class), $class, [...$lead, ...$this->notesOf($reading), ...$stale], $file);
        }

        $forcing = $forced ? $this->forcing($subject, $class, $code, $php, $map) : null;
        $replace = $forcing['replace'] ?? [];

        // What a replaced method did not check, or that Laravel could not call it, holds no longer once it is replaced.
        $notes = [...$lead, ...$this->notesOf($reading, array_keys($replace)), ...$stale, ...($forcing['notes'] ?? [])];
        $refused = [...($forcing['refused'] ?? []), ...$subject['refused']];

        if ($reading['missing'] === [] && $replace === []) {
            return new PolicyPlan($model, PlanAction::Keep, policy: $class, file: $file, notes: $notes, asides: $asides, refused: $refused, source: $code, package: $package, facts: $facts);
        }

        $namespace = $map['namespace'];
        $names = $forcing['names'] ?? $this->freshNames($subject, $code, $namespace);

        // Every method of this pass takes the acting user.
        if ($names['userImport']) {
            $php->addImport($namespace, $names['userClass'], $names['user']);
        }

        $record = $this->text->recordVariable($model);
        $add = [];

        foreach ($reading['missing'] as $name) {
            $add[$name] = $this->text->method($subject['abilities'][$name], $subject['wanted'][$name], $names['user'], $names['model'], $record);
        }

        // The model is imported only where a method of this pass takes a record.
        if ($names['modelImport'] && array_filter([...$add, ...$replace], self::takesRecord(...)) !== []) {
            $php->addImport($namespace, $model);
        }

        foreach ($replace as $name => $method) {
            $php->replaceMethod($map, $name, $method);
        }

        $php->addMethods($map, array_values($add));

        $result = $php->result();
        $unparsed = PhpFile::parses($result);

        if ($unparsed !== null) {
            return $this->skipped($subject, sprintf(self::RESULT_DOES_NOT_PARSE, $unparsed), $class, $notes);
        }

        return new PolicyPlan(
            $model,
            $replace === [] ? PlanAction::Add : PlanAction::Replace,
            policy: $class,
            file: $file,
            add: $add,
            replace: $replace,
            old: $forcing['old'] ?? [],
            notes: $notes,
            asides: [...$asides, ...($names['aside'] === null ? [] : [$names['aside']])],
            refused: $refused,
            source: $code,
            result: $result,
            package: $package,
            facts: $facts,
        );
    }

    /**
     * What a forced run does with the declared methods a class of the app
     * writes in its own file. Each is replaced by the generated method,
     * with three exceptions:
     *
     * A method that already is the generated one is left as it is and named
     * nowhere, so a run names only what it changes. It is asked before the
     * other two, and nothing is refused for it.
     *
     * A method that overrides a parent's method or implements an
     * interface's is refused: the generated signature may not fit the one
     * it has to fit, and a class with such a method does not load.
     *
     * In a class that is not loaded, what a method overrides cannot be
     * asked, so every method of a class that extends or implements
     * something is refused. The class is not loaded to find out.
     *
     * A method the class only inherits or takes from a trait is not in its
     * file and is never replaced: a note names those.
     *
     * @param  Subject  $subject
     * @param  ClassMap  $map
     *
     * @return Forcing
     */
    private function forcing(array $subject, string $class, string $code, PhpFile $php, array $map): array
    {
        $names = $this->freshNames($subject, $code, $map['namespace']);
        $record = $this->text->recordVariable($subject['model']);
        $loaded = class_exists($class, false);
        $taken = $this->takenAsRead($class, $php, $map);
        $replace = [];
        $old = [];
        $refused = [];
        $inherited = [];
        $written = 0;

        foreach ($subject['wanted'] as $name => $key) {
            $name = (string) $name;

            if (! isset($map['methods'][strtolower($name)])) {
                if (($loaded && method_exists($class, $name)) || isset($taken[strtolower($name)])) {
                    $inherited[] = $name;
                }

                continue;
            }

            $written++;
            $method = $this->text->method($subject['abilities'][$name], $key, $names['user'], $names['model'], $record);

            if ($this->isGeneratedAlready($class, $code, $name, $method)) {
                continue;
            }

            $reason = $this->whyNotReplaced($class, $name, $map, $loaded);

            if ($reason !== null) {
                $refused[] = $reason;

                continue;
            }

            $replace[$name] = $method;
            $old[$name] = (string) $php->methodText($map, $name);
        }

        $notes = $inherited === [] ? [] : [sprintf(self::INHERITED, implode(', ', $inherited), count($inherited) === 1 ? 'is' : 'are')];

        if ($replace === []) {
            $notes[] = $written > 0 && $refused === [] ? self::GENERATED_ALREADY : self::NOTHING_TO_REPLACE;
        }

        return ['replace' => $replace, 'old' => $old, 'refused' => $refused, 'notes' => $notes, 'names' => $names];
    }

    /**
     * The two type names of a method a run writes into this file, added or
     * replaced. The acting user's type, which is Laravel's base user class
     * or the contract, goes under the name the file has for it, whatever
     * that name is. Else it is imported under the name PolicyText gives it,
     * AuthUser for the base class, where that name is free. Else it is
     * written in full. The model goes the same way under its short name.
     * The type the file's own methods write for the user plays no part.
     * Asked of a copy of the file, so nothing is asked of the file itself
     * yet.
     *
     * @param  Subject  $subject
     *
     * @return FreshNames
     */
    private function freshNames(array $subject, string $code, string $namespace): array
    {
        $type = $this->userType->for($this->panelsOf($subject['entries']));
        $userClass = $type['class'];
        $model = $subject['model'];
        $full = static fn (string $class): string => '\\'.ltrim($class, '\\');
        $names = ['userClass' => $userClass, 'user' => $full($userClass), 'userImport' => false, 'model' => $full($model), 'modelImport' => false, 'aside' => $type['note']];
        $copy = PhpFile::read($code);

        if (! $copy instanceof PhpFile) {
            return $names;
        }

        $user = $copy->nameFor($namespace, $userClass);
        $alias = $this->text->userAlias($userClass);

        if ($user === null && $copy->isFree($namespace, $alias)) {
            // Asked for on the copy, so the model's name is worked out as if this import were written.
            $copy->addImport($namespace, $userClass, $alias);

            $user = $alias;
            $names['userImport'] = true;
        }

        $modelName = $copy->nameFor($namespace, $model);

        if ($modelName === null && $copy->isFree($namespace, self::shortOf($model))) {
            $modelName = self::shortOf($model);
            $names['modelImport'] = true;
        }

        return [...$names, 'user' => $user ?? $names['user'], 'model' => $modelName ?? $names['model']];
    }

    /**
     * Whether a method the file writes already is what a fresh run writes:
     * replacing it would leave the file byte for byte as it is. The
     * replacement is made on a copy of the file by the editor itself, so
     * the file's line ends and indentation play no part, and a blank, a
     * comment, the case of the name or the visibility each make a
     * difference.
     *
     * A method that lacks an import is never the generated one, and no
     * import has to be tried on the copy to know: where the file does not
     * import a class, a fresh run names it in full, or by a name the file
     * writes nowhere. So a policy a host keeps by hand as
     * view(AuthUser $authUser, ...) with the import of the base user class
     * under that alias is the generated one already.
     */
    private function isGeneratedAlready(string $class, string $code, string $name, string $method): bool
    {
        $copy = PhpFile::read($code);

        if (! $copy instanceof PhpFile) {
            return false;
        }

        $map = $copy->find($class);

        if (! is_array($map)) {
            return false;
        }

        $copy->replaceMethod($map, $name, $method);

        return $copy->result() === $code;
    }

    /**
     * Why a forced run does not replace a method that would change, or
     * null where it may.
     *
     * @param  ClassMap  $map
     */
    private function whyNotReplaced(string $class, string $name, array $map, bool $loaded): ?string
    {
        if (! $loaded) {
            return $map['extends'] || $map['implements'] ? sprintf(self::NOT_LOADED, $name, $class) : null;
        }

        try {
            $method = new ReflectionMethod($class, $name);

            if ($method->hasPrototype()) {
                $prototype = $method->getPrototype();

                return sprintf(self::OVERRIDES, $name, $prototype->class, $prototype->name);
            }
        } catch (Throwable) {
            // The loaded class is older than its file and has no such method yet: nothing it could override.
        }

        return null;
    }

    /**
     * A class's file, read: its text, the editor's view of it and the
     * class's map, or the reason one of them could not be had. The reason
     * names the file from the project root.
     *
     * @return Opened
     */
    private function open(string $class, ?string $file): array
    {
        $opened = ['code' => null, 'php' => null, 'map' => null, 'problem' => null, 'holdsNoClass' => false];

        if ($file === null) {
            return [...$opened, 'problem' => sprintf(self::FILE_OF_CLASS_NOT_READ, $class)];
        }

        $relative = $this->layout->relative($file);
        $code = is_file($file) && is_readable($file) ? file_get_contents($file) : false;

        if (! is_string($code)) {
            return [...$opened, 'problem' => sprintf(self::FILE_NOT_READ, $relative)];
        }

        $php = PhpFile::read($code);

        if (is_string($php)) {
            return [...$opened, 'code' => $code, 'problem' => $relative.' '.$php];
        }

        $map = $php->find($class);

        if (is_string($map)) {
            // The editor's reason where the file declares nothing of that name at all.
            return [...$opened, 'code' => $code, 'problem' => $relative.': '.$map, 'holdsNoClass' => $map === 'no class '.$class.' in the file'];
        }

        return [...$opened, 'code' => $code, 'php' => $php, 'map' => $map];
    }

    /**
     * What a class has of the methods the model needs. "Written in the
     * file" is the editor's map. "There" is the map, or what the loaded
     * class answers, so a method it inherits or takes from a trait counts.
     * A class that is not loaded is asked nothing, and is not loaded here:
     * for it, "there" is the map and what Laravel's own trait for policies
     * brings, where the class uses that trait alone.
     *
     * A method that is there is read for its key: its own strings where the
     * file holds it, else what the registry read of the method Laravel
     * calls. A method of Laravel's trait names no key.
     *
     * @param  Subject  $subject
     * @param  ClassMap|null  $map
     *
     * @return Reading
     */
    private function reading(array $subject, string $class, ?PhpFile $php, ?array $map): array
    {
        $loaded = class_exists($class, false);
        $taken = $php === null || $map === null ? [] : $this->takenAsRead($class, $php, $map);
        $missing = [];
        $notPublic = [];
        $notNaming = [];

        foreach ($subject['wanted'] as $name => $key) {
            $name = (string) $name;
            $written = $map['methods'][strtolower($name)] ?? null;
            $brought = $written === null ? ($taken[strtolower($name)] ?? null) : null;

            if ($written === null && $brought === null && ! ($loaded && method_exists($class, $name))) {
                $missing[] = $name;

                continue;
            }

            if (! ($written['public'] ?? $brought ?? self::isPublic($class, $name))) {
                $notPublic[] = $name;

                continue;
            }

            $names = $written !== null && $php !== null && $map !== null
                ? in_array($key, $php->strings($map, $name), true)
                : $brought === null && ! $this->registryReadsAsNotNaming($subject['entries'], $class, $subject['abilities'][$name]);

            if (! $names) {
                $notNaming[$name] = $key;
            }
        }

        return [
            'missing' => $missing,
            'notPublic' => $notPublic,
            'notNaming' => $notNaming,
            'hasBefore' => isset($map['methods']['before']) || ($loaded && method_exists($class, 'before')),
        ];
    }

    /**
     * The reports on methods that are there, in the order the abilities are
     * declared: first what Laravel cannot call, then what does not name its
     * key.
     *
     * @param  Reading  $reading
     * @param  list<string>  $replaced  the methods a forced run replaces: nothing is reported on those
     *
     * @return list<string>
     */
    private function notesOf(array $reading, array $replaced = []): array
    {
        $notes = [];

        foreach ($reading['notPublic'] as $name) {
            if (! in_array($name, $replaced, true)) {
                $notes[] = sprintf(self::NOT_PUBLIC, $name);
            }
        }

        foreach ($reading['notNaming'] as $name => $key) {
            if (! in_array((string) $name, $replaced, true)) {
                $notes[] = sprintf(self::DOES_NOT_NAME, $name, $key);
            }
        }

        return $notes;
    }

    /**
     * The methods that do not name their key, each with what it does
     * instead, as the class's own file has it: the file of a policy the run
     * does not edit, which is read as text. Where the file cannot be read or
     * does not hold the class, each is anything else.
     *
     * @param  array<string, string>  $notNaming  method name => the key it should name
     *
     * @return array<string, array{key: string, shape: MethodShape, checks: string|null}>
     */
    private function shapesInFileOf(string $class, array $notNaming): array
    {
        if ($notNaming === []) {
            return [];
        }

        $opened = $this->open($class, self::fileOf($class));

        return self::shaped($notNaming, $opened['php'], $opened['map']);
    }

    /**
     * The same from a file that is read already. A method the file does not
     * write itself, inherited or a trait's, is anything else.
     *
     * @param  array<string, string>  $notNaming  method name => the key it should name
     * @param  ClassMap|null  $map
     *
     * @return array<string, array{key: string, shape: MethodShape, checks: string|null}>
     */
    private static function shaped(array $notNaming, ?PhpFile $php, ?array $map): array
    {
        $shaped = [];

        foreach ($notNaming as $name => $key) {
            $shape = $php === null || $map === null ? null : $php->shapeOf($map, $name);

            $shaped[$name] = ['key' => $key, ...($shape ?? ['shape' => MethodShape::Other, 'checks' => null])];
        }

        return $shaped;
    }

    /**
     * Whether the registry's reading of this class says the method for the
     * ability is there and does not name its key.
     *
     * @param  list<EntityEntry>  $entries
     */
    private function registryReadsAsNotNaming(array $entries, string $class, string $ability): bool
    {
        foreach ($entries as $entry) {
            $report = $entry->policy;

            if ($report === null || $report->policy === null || strcasecmp(ltrim($report->policy, '\\'), ltrim($class, '\\')) !== 0) {
                continue;
            }

            if (($report->gaps[$ability] ?? null) === PolicyGap::KeyNotNamed) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether nothing can be added because the class cannot be read whole:
     * it is not loaded, and it extends a class or uses a trait, so a method
     * its own text lacks may still be there. Asked only where a method is
     * missing from the text.
     *
     * One trait is known: a class that extends nothing and uses Laravel's
     * own trait for policies, and no other, can be read whole.
     *
     * @param  ClassMap  $map
     */
    private function cannotBeReadWhole(string $class, PhpFile $php, array $map): bool
    {
        if (class_exists($class, false)) {
            return false;
        }

        return ($map['extends'] || $map['traits'] !== []) && ! $this->usesLaravelsTraitAlone($php, $map);
    }

    /**
     * The methods a class that is not loaded has beside the ones its file
     * writes: the four of Laravel's own trait for policies, where the class
     * extends nothing and uses that trait alone. None for a loaded class,
     * which answers for itself, and none for any other class.
     *
     * @param  ClassMap  $map
     *
     * @return array<string, bool> by name in lower case, whether the method is public
     */
    private function takenAsRead(string $class, PhpFile $php, array $map): array
    {
        return ! class_exists($class, false) && $this->usesLaravelsTraitAlone($php, $map) ? self::LARAVELS_TRAIT_METHODS : [];
    }

    /**
     * Whether a class extends nothing and uses exactly one trait, Laravel's
     * own for policies. The trait's name is read as the file writes it: by
     * an import, an alias or in full.
     *
     * @param  ClassMap  $map
     */
    private function usesLaravelsTraitAlone(PhpFile $php, array $map): bool
    {
        if ($map['extends'] || count($map['traits']) !== 1) {
            return false;
        }

        $trait = $php->classFor($map['namespace'], $map['traits'][0]);

        return $trait !== null && self::same($trait, self::LARAVELS_TRAIT);
    }

    /**
     * The public methods written in the file that are named for no declared
     * ability and ask for the key this package would build for the model and
     * that name, or for that name with dashes: methods for abilities a
     * resource declared once. A helper, a method written to another key
     * pattern and Laravel's own before() are not among them.
     *
     * @param  Subject  $subject
     * @param  ClassMap  $map
     *
     * @return list<string>
     */
    private function methodsForNoAbility(array $subject, PhpFile $php, array $map): array
    {
        $notes = [];

        foreach ($map['methods'] as $lower => $method) {
            if (! $method['public'] || $lower === 'before' || in_array($lower, $subject['declared'], true)) {
                continue;
            }

            $strings = $php->strings($map, $method['name']);

            if ($strings !== [] && array_intersect($this->keysBuiltFor($subject['entries'], $method['name']), $strings) !== []) {
                $notes[] = sprintf(self::FOR_NO_ABILITY, $method['name']);
            }
        }

        return $notes;
    }

    /**
     * The keys the key builder gives for a method's name as an ability, and
     * for that name with dashes, on each of the model's entries. Each is
     * asked with the entry's panel current, as the registry asks, and a
     * builder that throws gives no key.
     *
     * @param  list<EntityEntry>  $entries
     *
     * @return list<string>
     */
    private function keysBuiltFor(array $entries, string $name): array
    {
        $builder = $this->keyBuilder();
        $panels = Filament::getPanels();
        $keys = [];

        foreach ($entries as $entry) {
            foreach (array_unique([$name, Str::kebab($name)]) as $ability) {
                $ask = static fn (): string => $builder->key($entry->entity, $ability);

                try {
                    $key = isset($panels[$entry->entity->panel]) ? $this->context->within($panels[$entry->entity->panel], $ask) : $ask();
                } catch (Throwable) {
                    continue;
                }

                if ($key !== '' && ! in_array($key, $keys, true)) {
                    $keys[] = $key;
                }
            }
        }

        return $keys;
    }

    /**
     * The key builder, chosen as the registry chooses it: the class the
     * config names where it fits the contract and can be made, else the
     * package's own.
     */
    private function keyBuilder(): BuildsPermissionKeys
    {
        if ($this->builder !== null) {
            return $this->builder;
        }

        $class = config('fin-protector.resolvers.keys');

        try {
            $made = is_string($class) && class_exists($class) && is_a($class, BuildsPermissionKeys::class, true) ? $this->container->make($class) : null;
        } catch (Throwable) {
            $made = null;
        }

        return $this->builder = $made instanceof BuildsPermissionKeys ? $made : $this->container->make(KeyBuilder::class);
    }

    /**
     * Across the plans: where more than one plan would write one file, none
     * of them does.
     *
     * @param  list<PolicyPlan>  $plans
     *
     * @return list<PolicyPlan>
     */
    private function oneFileEach(array $plans): array
    {
        $writers = [];

        foreach ($plans as $index => $plan) {
            if ($plan->writes() && $plan->file !== null) {
                $writers[$this->layout->real($plan->file)][] = $index;
            }
        }

        foreach ($writers as $indexes) {
            if (count($indexes) < 2) {
                continue;
            }

            foreach ($indexes as $index) {
                $plan = $plans[$index];

                $plans[$index] = $plan->with(
                    action: PlanAction::Skip,
                    file: null,
                    add: [],
                    replace: [],
                    old: [],
                    result: null,
                    refused: [sprintf(self::ONE_FILE, count($indexes), $this->layout->relative((string) $plan->file)), ...$plan->refused],
                );
            }
        }

        return $plans;
    }

    /**
     * One skipped plan per resource whose model class does not exist, under
     * the resource's class.
     *
     * @return list<PolicyPlan>
     */
    private function resourcesWithoutModel(): array
    {
        $plans = [];

        foreach ($this->registry->entities() as $entry) {
            if ($entry->entity->type === EntityType::Resource && $entry->entity->model === null) {
                $plans[$entry->entity->class] ??= new PolicyPlan($entry->entity->class, PlanAction::Skip, refused: [self::NO_MODEL], facts: new PolicyFacts);
            }
        }

        return array_values($plans);
    }

    /**
     * The plans of the models asked for, in the order they stand in.
     *
     * @param  list<PolicyPlan>  $plans
     * @param  list<string>|null  $models
     *
     * @return list<PolicyPlan>
     */
    private function asked(array $plans, ?array $models): array
    {
        if ($models === null) {
            return $plans;
        }

        $names = self::named($models);

        return array_values(array_filter($plans, static fn (PolicyPlan $plan): bool => in_array(strtolower(ltrim($plan->model, '\\')), $names, true)));
    }

    /**
     * Class names as they are compared: in lower case, with no leading
     * backslash. What is no text is left out.
     *
     * @param  array<array-key, mixed>  $classes
     *
     * @return list<string>
     */
    private static function named(array $classes): array
    {
        return array_values(array_map(static fn (string $class): string => strtolower(ltrim($class, '\\')), array_filter($classes, 'is_string')));
    }

    /**
     * A plan that writes nothing, with the reason first and then what the
     * model's abilities themselves could not be given.
     *
     * It carries the policy's file only where the refusal is about adding
     * to a policy that was read and is left as it is: such a policy can
     * still be registered. Every other skipped plan carries none. The facts
     * are the subject's, as the caller left them.
     *
     * @param  Subject  $subject
     * @param  list<string>  $notes
     */
    private function skipped(array $subject, string $reason, ?string $policy = null, array $notes = [], ?string $file = null): PolicyPlan
    {
        return new PolicyPlan(
            $subject['model'],
            PlanAction::Skip,
            policy: $policy,
            file: $file,
            notes: $notes,
            refused: [$reason, ...$subject['refused']],
            package: $subject['target']->package,
            facts: $subject['facts'],
        );
    }

    /**
     * The other model a namesake's policy belongs to: the class it is
     * registered for, else the model it is named for.
     */
    private function answeredFor(string $model, string $policy): ?string
    {
        foreach (Gate::policies() as $class => $registered) {
            if (is_string($registered) && self::same($registered, $policy) && ! self::same((string) $class, $model)) {
                return ltrim((string) $class, '\\');
            }
        }

        return $this->owner->namedFor($policy);
    }

    /**
     * The parent class whose policy answers for the model: the parent the
     * policy is registered for, else the parent whose attribute names it,
     * else the class the model extends. The attribute is read by its name
     * and its argument, and is never built.
     */
    private function parentAnsweredFor(string $model, string $policy): string
    {
        try {
            foreach (Gate::policies() as $class => $registered) {
                if (is_string($registered) && self::same($registered, $policy) && is_subclass_of($model, (string) $class)) {
                    return ltrim((string) $class, '\\');
                }
            }

            $parents = [];
            $class = new ReflectionClass($model);

            while (($class = $class->getParentClass()) !== false) {
                $parents[] = $class;
            }

            foreach ($parents as $parent) {
                foreach ($parent->getAttributes() as $attribute) {
                    if (strcasecmp($attribute->getName(), self::USE_POLICY) !== 0) {
                        continue;
                    }

                    $arguments = $attribute->getArguments();
                    $named = $arguments[0] ?? $arguments['class'] ?? null;

                    if (is_string($named) && self::same($named, $policy)) {
                        return $parent->getName();
                    }
                }
            }

            if ($parents !== []) {
                return $parents[0]->getName();
            }
        } catch (Throwable) {
            // A parent that cannot be read is not named.
        }

        return 'a parent class';
    }

    /**
     * The ids of the panels that offer the model, each once.
     *
     * @param  list<EntityEntry>  $entries
     *
     * @return list<string>
     */
    private function panelsOf(array $entries): array
    {
        return array_values(array_unique(array_map(static fn (EntityEntry $entry): string => $entry->entity->panel, $entries)));
    }

    /**
     * Whether Laravel can call a method the loaded class has.
     */
    private static function isPublic(string $class, string $method): bool
    {
        try {
            return (new ReflectionMethod($class, $method))->isPublic();
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * Whether a generated method takes a record beside the user: its first
     * line then has two parameters.
     */
    private static function takesRecord(string $method): bool
    {
        return str_contains(explode("\n", $method, 2)[0], ', ');
    }

    /**
     * The file of a class that is loaded, as a full path, or null where the
     * class is not loaded or has no file on disk.
     */
    private static function fileOf(?string $class): ?string
    {
        if ($class === null || ! class_exists($class, false)) {
            return null;
        }

        $file = (new ReflectionClass($class))->getFileName();

        return is_string($file) && is_file($file) ? $file : null;
    }

    /**
     * Whether the Gate's own map holds a policy class for the model that is
     * not there. A class whose file fails while it loads counts as there:
     * that policy cannot be made, and it is not gone. A Gate that cannot be
     * asked says nothing.
     */
    private static function isGone(string $model): bool
    {
        try {
            $registered = Gate::policies()[$model] ?? null;

            return is_string($registered) && ! class_exists($registered);
        } catch (Throwable) {
            return false;
        }
    }

    private static function same(string $one, string $other): bool
    {
        return strcasecmp(ltrim($one, '\\'), ltrim($other, '\\')) === 0;
    }

    private static function shortOf(string $class): string
    {
        $cut = strrpos($class, '\\');

        return $cut === false ? $class : substr($class, $cut + 1);
    }

    private static function namespaceOf(string $class): string
    {
        $class = ltrim($class, '\\');
        $cut = strrpos($class, '\\');

        return $cut === false ? '' : substr($class, 0, $cut);
    }
}

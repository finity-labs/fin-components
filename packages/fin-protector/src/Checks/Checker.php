<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\Collision;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Enums\MethodShape;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\PolicyOwnership;
use FinityLabs\FinProtector\Enums\RegistrationState;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Generator\ModelNames;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\PolicyFacts;
use FinityLabs\FinProtector\Generator\PolicyOwner;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\PolicyTargets;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Generator\ProviderCall;
use FinityLabs\FinProtector\Generator\ProviderCalls;
use FinityLabs\FinProtector\Generator\RegistrationPlan;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Generator\RowPlan;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Policies\RolePolicy;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * What is missing or wrong, as findings. It reads what the registry collected,
 * what the pages and widgets ask for, what the plans of a run know, the calls
 * of the provider the generator writes and the permission rows, and judges
 * nothing a second way. It writes nothing, starts no process and asks nothing.
 *
 * One fact is one finding. A fact is seen in several places, and which of
 * them names it is settled here: a model has at most one finding about the
 * state of its policy, a model with no policy has none about its missing
 * methods, and what the registry saw of a policy or an ability is left to the
 * plan that carries it whole.
 */
final class Checker
{
    private const GENERATE = 'php artisan fin-protector:generate';

    private const GENERATE_FOR = self::GENERATE.' %s';

    private const GENERATE_ROWS = self::GENERATE.' --rows';

    private const OR_ACCEPT = ', or accept the finding';

    /** What follows from a missing policy or method, by who gets in. */
    private const OPEN = ', so it is open to every panel user';

    private const REFUSED = ', so it is refused for everyone';

    private const OPEN_AND_REFUSED = ', so it is open to every panel user on %s and refused for everyone on %s';

    private const NOT_CALLED = ', so Laravel does not call it and it is refused for everyone';

    private const NO_POLICY = 'no policy';

    private const NO_ABILITY = 'no policy and no ability declared';

    private const NOT_ITS_OWN = 'no policy of its own: %s, the policy of %s, decides who gets in';

    private const ANOTHER_MODEL = 'another model';

    /** The planner's note on a package's model, which a plan that creates no policy does not carry. */
    private const CONSOLE = 'a policy that only a panel registers is not seen from the console';

    private const CORRECT_THE_ABILITIES = 'correct the abilities that get no policy method (%s), then run '.self::GENERATE_FOR;

    private const DECLARE_AN_ABILITY = 'declare an ability';

    private const GONE_IN_THE_PROVIDER = '%s registers %s for it, and that class does not exist';

    private const GONE = 'Laravel has a policy class for it that does not exist (%s)';

    private const TAKE_THE_LINE_OUT = 'take the line out of %s';

    private const THEN_GENERATE = ', then run '.self::GENERATE_FOR;

    private const TAKE_THE_CALL_OUT = 'take out the Gate::policy() call that names the class, or restore the class';

    private const NOT_MADE = 'its policy %s could not be made: %s';

    private const NOT_MADE_UNKNOWN = 'its policy could not be made: %s';

    private const MEND = 'mend %s';

    private const MEND_UNKNOWN = 'mend the policy the message names';

    private const NOT_READ = '%s answers for it and could not be read, so its methods were not checked';

    private const NOT_READ_UNKNOWN = 'its policy could not be planned, so nothing of it was checked';

    private const NOT_PLANNED = 'the model could not be planned, so nothing of it was checked';

    private const SEE_WHY = 'run '.self::GENERATE.' --dry-run to see why';

    private const NOT_IN_FORCE = '%s holds its policy %s, which is not in force: Laravel gives %s for the model';

    private const NOT_IN_FORCE_NO_FILE = 'its policy %s is written and not in force: Laravel gives %s for the model';

    private const THEN = ', then ';

    private const NAMES_ANOTHER = '%s names %s for the model: take that line out, then run '.self::GENERATE;

    private const REGISTER_IT = 'register it with Gate::policy() in a provider\'s boot()';

    private const NO_METHOD = '%s has no method for %s';

    private const STOP_DECLARING = 'stop declaring the ability (except, or the add list of its overrides entry), register a policy of your own for the model, or accept the finding';

    private const ADD_THE_METHOD = 'add the method to %s';

    private const NOT_PUBLIC = '%s::%s() is not public';

    private const MAKE_PUBLIC = 'make the method public in %s';

    private const STALE = '%s::%s() checks %s, and the editor shows %s';

    private const CHANGE_THE_KEY = 'change %s to %s in %s';

    private const PIN_THE_KEY = 'pin %s as the ability\'s key with keys: on the attribute or under overrides in config/fin-protector.php, or accept the finding';

    private const YES = '%s::%s() answers yes to everyone and does not check %s';

    private const CHECK_THE_KEY = 'check the key in the method, or accept the finding';

    private const A_POLICY_OF_YOUR_OWN = 'register a policy of your own for the model, or accept the finding';

    private const NO_KEY = '%s has no key and gets no policy method';

    private const PIN_A_KEY = 'pin a key for it with keys: on the attribute or under overrides in config/fin-protector.php';

    private const SEVERAL_KEYS = '%s has %d keys (%s) and gets no policy method';

    private const PIN_ONE_KEY = 'pin one key for it on every resource of the model, with keys: on the attribute or under overrides in config/fin-protector.php';

    private const NO_METHOD_NAME = '%s cannot be a method\'s name and gets no policy method';

    private const RENAME = 'rename the ability';

    private const OUTRANKED = '%s registers %s for it and Laravel gives %s, so the line does nothing';

    private const NO_ROW = 'no row on %s';

    private const TWIN = 'its row on %s is stored as %s, so a check for %s finds no row';

    private const PIN_THE_SPELLING = 'pin %s with key: or keys:, or correct the row\'s name in the database';

    private const DOES_NOT_CHECK = 'does not check %s';

    private const MAY_ANSWER_FIRST = 'may answer before any method';

    private const FOR_NO_MODEL = 'in force for no model';

    private const DECLARED_BY_NOTHING = 'declared by nothing; %d %s';

    private const LIST_THE_KEY = 'list the key under custom in config/fin-protector.php to declare it';

    private const HELD_BY_NO_ROLE = 'no role holds it';

    private const ROLES_NOT_READ = 'the roles could not be read: %s';

    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly FindingTexts $texts,
        private readonly PolicyPlanner $policies,
        private readonly RegistrationPlanner $registrations,
        private readonly RowPlanner $rows,
        private readonly ProviderCalls $calls,
        private readonly PolicyOwner $owner,
        private readonly PolicyTargets $targets,
        private readonly PolicyText $policyText,
        private readonly RowReading $reading,
        private readonly SuperAdminReading $superAdmin,
        private readonly PlanLines $lines,
        private readonly ModelNames $names,
        private readonly HostLayout $layout,
        private readonly AcceptList $accepted,
        private readonly AccessReading $access,
        private readonly PanelReading $panels,
    ) {}

    /**
     * Everything the check finds, each thing read once: the plans a run of
     * the generator would make for the whole app, what they and the registry
     * show, the notes, the super admin role the config names, and the rows as
     * skipped where they, or the roles that hold them, cannot be read. What
     * the config's accept list names is marked, and what is wrong with the
     * list is found too.
     */
    public function result(): CheckResult
    {
        $plans = $this->policies->plan();
        $registration = $this->registrations->plan($plans);
        $rowPlans = $this->rows->plan(null);

        $skipped = $rowNotes = $superAdmin = [];

        try {
            $rowNotes = $this->rowNotes($rowPlans);
            $superAdmin = [...$this->superAdmin->findings($rowPlans), ...$this->panels->people($rowPlans)];
        } catch (QueryException $thrown) {
            // The permission table answered and the roles did not. No row is judged then, not even one the plans know of.
            $rowPlans = $rowNotes = [];
            // What takes no table to know is said all the same.
            $superAdmin = $this->superAdmin->findings([]);
            $skipped = [['part' => CheckResult::ROWS, 'reason' => sprintf(self::ROLES_NOT_READ, rtrim(Text::oneLine($thrown->getMessage()), '.'))]];
        }

        $findings = [
            ...$this->found($plans, $registration, $rowPlans),
            ...$this->customRules($plans),
            ...$this->access->notes(),
            ...$this->panels->notes(),
            ...$this->unusedFiles($plans),
            ...$rowNotes,
            ...$superAdmin,
        ];

        foreach ($rowPlans as $plan) {
            $reason = $this->lines->whyNoRows($plan);

            if ($reason !== null) {
                // The state is the database's, so every guard has the same one.
                $skipped = [['part' => CheckResult::ROWS, 'reason' => $reason]];

                break;
            }
        }

        $findings = $this->accepted->apply($findings, $skipped !== []);

        return new CheckResult(CheckResult::inOrder($findings), $skipped);
    }

    /**
     * The errors and warnings, before anything is accepted, in no order that
     * counts: CheckResult::inOrder() makes the one they are printed in. It
     * reads the registry, the pages and widgets of the panels and the
     * provider the generator writes, and beside those only what it is handed:
     * no statement is sent, and Laravel is asked for no policy.
     *
     * @param  list<PolicyPlan>  $plans
     * @param  list<RowPlan>  $rowPlans
     *
     * @return list<CheckFinding>
     */
    public function found(array $plans, RegistrationPlan $registration, array $rowPlans): array
    {
        $calls = $this->calls->read();
        $entries = $this->entriesByModel();
        $withoutModel = $this->resourcesWithoutModel();

        $findings = [...$this->mistakes($plans), ...$this->collisions()];

        foreach ($plans as $plan) {
            // The registry has said of such a resource that its model does not exist.
            if ($plan->facts === null || isset($withoutModel[ModelNames::spelled($plan->model)])) {
                continue;
            }

            $of = $entries[ModelNames::spelled($plan->model)] ?? [];

            array_push(
                $findings,
                ...$this->state($plan, $plan->facts, $registration, $calls, $of),
                ...$this->methods($plan, $plan->facts, $of),
                ...$this->abilitiesWithoutMethod($plan, $plan->facts, $of),
            );
        }

        array_push($findings, ...$this->goneCalls($calls, $plans, $registration), ...$this->outranked($calls, $plans), ...$this->rowsOf($rowPlans), ...$this->access->findings(), ...$this->panels->findings());

        return self::eachOnce($findings);
    }

    /**
     * What is to say of the model's policy as a whole: the first that holds,
     * and at most one.
     *
     * @param  list<ProviderCall>  $calls
     * @param  list<EntityEntry>  $entries  the model's resources, on every panel
     *
     * @return list<CheckFinding>
     */
    private function state(PolicyPlan $plan, PolicyFacts $facts, RegistrationPlan $registration, array $calls, array $entries): array
    {
        return match (true) {
            $facts->gone => [$this->gone($plan, $facts, $calls)],
            $facts->notMade !== null => [$this->notMade($plan, $facts)],
            // While a panel registers the shipped role policy the plan names no ownership. What the host's own lacks is told by its methods.
            $facts->isRoleModel => [],
            $facts->notRead !== null => [new CheckFinding(
                CheckType::NotChecked,
                $plan->model,
                $facts->policy === null ? self::NOT_READ_UNKNOWN : sprintf(self::NOT_READ, $facts->policy),
                self::tidy($facts->notRead),
                file: $this->fromTheRoot($facts->policyFile),
                model: $plan->model,
            )],
            $plan->notInForce !== null => [$this->notInForce($plan, $facts, $registration)],
            $facts->ownership === PolicyOwnership::None, $facts->ownership === PolicyOwnership::Namesake => [$this->noPolicy($plan, $facts, $entries)],
            $facts->ownership === null => [new CheckFinding(
                CheckType::NotChecked,
                $plan->model,
                self::NOT_PLANNED,
                $plan->refused === [] ? self::SEE_WHY : self::tidy($plan->refused[0]),
                model: $plan->model,
            )],
            default => [],
        };
    }

    /**
     * @param  list<ProviderCall>  $calls
     */
    private function gone(PolicyPlan $plan, PolicyFacts $facts, array $calls): CheckFinding
    {
        foreach ($calls as $call) {
            if ($call->gone() && ModelNames::spelled($call->model) === ModelNames::spelled($plan->model)) {
                $provider = $this->layout->relative($call->file);

                return new CheckFinding(
                    CheckType::PolicyClassGone,
                    $plan->model,
                    sprintf(self::GONE_IN_THE_PROVIDER, $provider, $call->policy),
                    // The generator writes the role model no policy: the shipped one decides once the line is out.
                    sprintf(self::TAKE_THE_LINE_OUT, $provider).($facts->isRoleModel ? '' : sprintf(self::THEN_GENERATE, $this->nameOf($plan))),
                    file: $provider,
                    model: $plan->model,
                );
            }
        }

        return new CheckFinding(CheckType::PolicyClassGone, $plan->model, sprintf(self::GONE, self::tidy((string) $facts->notMade)), self::TAKE_THE_CALL_OUT, model: $plan->model);
    }

    private function notMade(PolicyPlan $plan, PolicyFacts $facts): CheckFinding
    {
        $file = $this->fromTheRoot($facts->policyFile);
        $message = self::tidy((string) $facts->notMade);

        return new CheckFinding(
            CheckType::PolicyNotMade,
            $plan->model,
            $facts->policy === null ? sprintf(self::NOT_MADE_UNKNOWN, $message) : sprintf(self::NOT_MADE, $facts->policy, $message),
            $file === null ? self::MEND_UNKNOWN : sprintf(self::MEND, $file),
            file: $file,
            model: $plan->model,
        );
    }

    private function notInForce(PolicyPlan $plan, PolicyFacts $facts, RegistrationPlan $registration): CheckFinding
    {
        $file = $this->fromTheRoot($plan->file);
        $given = $facts->policy ?? self::NO_POLICY;

        return new CheckFinding(
            CheckType::PolicyNotInForce,
            $plan->model,
            $file === null ? sprintf(self::NOT_IN_FORCE_NO_FILE, (string) $plan->policy, $given) : sprintf(self::NOT_IN_FORCE, $file, (string) $plan->policy, $given),
            $this->intoForce($plan, $registration),
            file: $file,
            model: $plan->model,
        );
    }

    /**
     * What brings a written policy into force. A run does where it registers
     * it. Where the run cannot write the call or the provider's entry, its
     * own line says what to add by hand, and that line is handed on.
     */
    private function intoForce(PolicyPlan $plan, RegistrationPlan $registration): string
    {
        $call = $registration->of($plan->model);
        $waits = in_array(RegistrationPlan::WAITS_FOR_CLASS_MAP, self::waitsOf($registration, $plan->model), true);
        $after = preg_replace('/^: /', '', $this->lines->afterNotInForce($plan, $registration, $waits)) ?? '';

        if ($registration->bringsIntoForce($plan->model)) {
            return self::GENERATE.($after === '' ? '' : self::THEN.$after);
        }

        // Asked for this one line alone, so it need not be found among the others by its words.
        $blocked = match (true) {
            $call?->state === RegistrationState::Blocked => $registration->with(registrations: [$call], entry: null),
            $call !== null && $registration->entry === RegistrationState::Blocked => $registration->with(registrations: []),
            default => null,
        };

        if ($blocked !== null) {
            return self::tidy($this->lines->registration($blocked)[0]['right'] ?? self::REGISTER_IT);
        }

        if ($call?->state === RegistrationState::Another) {
            return sprintf(self::NAMES_ANOTHER, $this->fromTheRoot($registration->providerFile) ?? '', (string) $call->named);
        }

        return $after === '' ? self::REGISTER_IT : $after;
    }

    /**
     * A model with no policy, or with another model's. A namesake's policy
     * decides who gets in, so that line says neither that the resource is
     * open nor that it is closed.
     *
     * @param  list<EntityEntry>  $entries
     */
    private function noPolicy(PolicyPlan $plan, PolicyFacts $facts, array $entries): CheckFinding
    {
        $isNamesakes = $facts->ownership === PolicyOwnership::Namesake;
        $oldFile = self::namesOldFile($plan) ? $this->fromTheRoot($facts->movedFrom[0] ?? null) : null;
        [$warning, $itsWayOut] = self::halves($plan->warnings[0] ?? '');

        $base = match (true) {
            $isNamesakes => sprintf(self::NOT_ITS_OWN, (string) $facts->policy, $facts->namesake ?? self::ANOTHER_MODEL),
            $facts->staysOpen => self::NO_ABILITY,
            default => self::NO_POLICY,
        };

        $aside = array_filter([$isNamesakes ? '' : $warning, $plan->package === null ? '' : self::CONSOLE], static fn (string $part): bool => $part !== '');

        $wayOut = match (true) {
            $plan->action === PlanAction::Create && $itsWayOut !== '' => $itsWayOut,
            $plan->action === PlanAction::Create => sprintf(self::GENERATE_FOR, $this->nameOf($plan)),
            // The planner puts a reason of the plan's own before what each ability was refused.
            count($plan->refused) > count($facts->noMethod) => self::tidy($plan->refused[0]),
            $facts->noMethod !== [] => sprintf(self::CORRECT_THE_ABILITIES, implode(', ', array_keys($facts->noMethod)), $this->nameOf($plan)),
            default => self::DECLARE_AN_ABILITY,
        };

        return new CheckFinding(
            CheckType::NoPolicy,
            $plan->model,
            $base.($aside === [] ? '' : ' ('.implode('; ', $aside).')').($isNamesakes ? '' : $this->effect($entries)),
            $wayOut.($plan->package !== null || $wayOut === self::DECLARE_AN_ABILITY ? self::OR_ACCEPT : ''),
            file: $oldFile,
            model: $plan->model,
        );
    }

    /**
     * What is wrong with the declared methods of the policy the plan is
     * about: the one Laravel gives, or the written one that is not in force.
     *
     * @param  list<EntityEntry>  $entries
     *
     * @return list<CheckFinding>
     */
    private function methods(PolicyPlan $plan, PolicyFacts $facts, array $entries): array
    {
        $read = $this->policyRead($plan, $facts);

        if ($read === null) {
            return [];
        }

        ['policy' => $policy, 'file' => $file] = $read;
        $where = $file ?? $policy;
        $byHand = $facts->isRoleModel ? self::OR_ACCEPT : '';
        $findings = [];

        $finding = static fn (CheckType $type, string $method, string $subject, string $text, string $wayOut): CheckFinding => new CheckFinding($type, $subject, $text, $wayOut, file: $file, model: $plan->model, method: $method);

        foreach ($facts->missing as $method) {
            $declaring = array_values(array_filter($entries, fn (EntityEntry $entry): bool => $this->declaresMethod($entry, $method)));

            $findings[] = $finding(CheckType::NoMethod, $method, $facts->abilities[$method][0] ?? $method, sprintf(self::NO_METHOD, $policy, $method).$this->effect($declaring), match (true) {
                $facts->isRoleModel => sprintf(self::ADD_THE_METHOD, $policy).self::OR_ACCEPT,
                $facts->editable => sprintf(self::GENERATE_FOR, $this->nameOf($plan)),
                default => self::STOP_DECLARING,
            });
        }

        foreach ($facts->notPublic as $method) {
            $findings[] = $finding(CheckType::PolicyMethodNotPublic, $method, $facts->abilities[$method][0] ?? $method, sprintf(self::NOT_PUBLIC, $policy, $method).self::NOT_CALLED, sprintf(self::MAKE_PUBLIC, $where).$byHand);
        }

        foreach ($facts->notNaming as $method => $not) {
            $method = (string) $method;
            $checks = (string) $not['checks'];

            if ($not['shape'] === MethodShape::OneCheck) {
                // The edit, and never a forced run: a check of another key can be meant, and nothing read here tells.
                $findings[] = $finding(CheckType::StaleKey, $method, $not['key'], sprintf(self::STALE, $policy, $method, $checks, $not['key']), match (true) {
                    $facts->isRoleModel => sprintf(self::CHANGE_THE_KEY, $checks, $not['key'], $where).self::OR_ACCEPT,
                    $facts->editable => sprintf(self::CHANGE_THE_KEY, $checks, $not['key'], $where),
                    default => sprintf(self::PIN_THE_KEY, $checks),
                });
            } elseif ($not['shape'] === MethodShape::Yes) {
                $findings[] = $finding(CheckType::AnswersYes, $method, $not['key'], sprintf(self::YES, $policy, $method, $not['key']), $facts->editable || $facts->isRoleModel ? self::CHECK_THE_KEY : self::A_POLICY_OF_YOUR_OWN);
            }
        }

        return $findings;
    }

    /**
     * Each declared ability that can get no policy method, whatever is said
     * of the model's policy: no run of the generator settles it.
     *
     * @param  list<EntityEntry>  $entries
     *
     * @return list<CheckFinding>
     */
    private function abilitiesWithoutMethod(PolicyPlan $plan, PolicyFacts $facts, array $entries): array
    {
        $findings = [];

        foreach ($facts->noMethod as $ability => $reason) {
            $ability = (string) $ability;
            $declaring = array_values(array_filter($entries, static fn (EntityEntry $entry): bool => in_array($ability, $entry->entity->abilities, true)));
            $keys = array_values(array_unique(array_filter(array_map(static fn (EntityEntry $entry): ?string => $entry->keys[$ability] ?? null, $declaring), is_string(...))));

            [$text, $wayOut] = match ($reason) {
                'no-key' => [sprintf(self::NO_KEY, $ability), self::PIN_A_KEY],
                'several-keys' => [sprintf(self::SEVERAL_KEYS, $ability, count($keys), implode(', ', $keys)), self::PIN_ONE_KEY],
                default => [sprintf(self::NO_METHOD_NAME, $ability), self::RENAME],
            };

            $findings[] = new CheckFinding(
                CheckType::NoMethod,
                count($keys) === 1 ? $keys[0] : ltrim($plan->model, '\\').'::'.$ability,
                $text.$this->effect($declaring),
                $wayOut,
                model: $plan->model,
                method: $ability,
            );
        }

        return $findings;
    }

    /**
     * The calls of the provider whose policy class does not exist, for any
     * model, also one no resource shows. Left out is a model whose own
     * finding stands for the call: Laravel met the class there, or the
     * model's policy, written or due, waits for that line to go. Left out
     * too is a call that names the very class a run writes for the model: it
     * is right, and the model has no policy until the run has written it.
     *
     * @param  list<ProviderCall>  $calls
     * @param  list<PolicyPlan>  $plans
     *
     * @return list<CheckFinding>
     */
    private function goneCalls(array $calls, array $plans, RegistrationPlan $registration): array
    {
        $said = $toCome = [];

        foreach ($plans as $plan) {
            if ($plan->action === PlanAction::Create) {
                $toCome[ModelNames::spelled($plan->model)] = ModelNames::spelled((string) $plan->policy);
            }

            if ($plan->facts?->gone === true || $plan->notInForce !== null || $registration->of($plan->model)?->state === RegistrationState::Another) {
                $said[ModelNames::spelled($plan->model)] = true;
            }
        }

        $findings = [];

        foreach ($calls as $call) {
            $model = ModelNames::spelled($call->model);
            $isToCome = ($toCome[$model] ?? null) === ModelNames::spelled($call->policy);

            if ($call->gone() && ! $isToCome && ! isset($said[$model])) {
                $provider = $this->layout->relative($call->file);

                $findings[] = new CheckFinding(
                    CheckType::PolicyClassGone,
                    $call->model,
                    sprintf(self::GONE_IN_THE_PROVIDER, $provider, $call->policy),
                    sprintf(self::TAKE_THE_LINE_OUT, $provider),
                    file: $provider,
                    model: $call->model,
                );
            }
        }

        return $findings;
    }

    /**
     * The calls of the provider that do nothing, because Laravel gives
     * another class for their model. Not said of a model whose written policy
     * is not in force: that is the finding there. A call for a model no plan
     * is about is passed over.
     *
     * @param  list<ProviderCall>  $calls
     * @param  list<PolicyPlan>  $plans
     *
     * @return list<CheckFinding>
     */
    private function outranked(array $calls, array $plans): array
    {
        $models = [];

        foreach ($plans as $plan) {
            if ($plan->notInForce === null) {
                $models[ModelNames::spelled($plan->model)] = $plan->model;
            }
        }

        $findings = [];

        foreach ($calls as $call) {
            $model = $models[ModelNames::spelled($call->model)] ?? null;

            if ($model !== null && $call->outranked()) {
                $provider = $this->layout->relative($call->file);

                $findings[] = new CheckFinding(
                    CheckType::CallOutranked,
                    $model,
                    sprintf(self::OUTRANKED, $provider, $call->policy, (string) $call->held),
                    sprintf(self::TAKE_THE_LINE_OUT, $provider),
                    file: $provider,
                    model: $model,
                );
            }
        }

        return $findings;
    }

    /**
     * The keys with no row and the keys whose row is stored in another
     * spelling, on each guard whose rows were read. What a plan was refused
     * a row for is not read here: the registry has a mistake for each.
     *
     * @param  list<RowPlan>  $rowPlans
     *
     * @return list<CheckFinding>
     */
    private function rowsOf(array $rowPlans): array
    {
        $findings = [];

        foreach ($rowPlans as $plan) {
            if ($plan->state !== RowsState::Ready) {
                continue;
            }

            foreach ($plan->due as $key) {
                $findings[] = new CheckFinding(CheckType::NoRow, $key, sprintf(self::NO_ROW, $plan->guard), self::GENERATE_ROWS, guard: $plan->guard);
            }

            foreach ($plan->twins as $key => $stored) {
                $findings[] = new CheckFinding(CheckType::RowInAnotherSpelling, (string) $key, sprintf(self::TWIN, $plan->guard, $stored, $key), sprintf(self::PIN_THE_SPELLING, $stored), guard: $plan->guard);
            }
        }

        return $findings;
    }

    /**
     * The notes on the developer's own rules: a method that does not check
     * its key and is neither an old key nor an answer of yes, and a before()
     * method.
     *
     * @param  list<PolicyPlan>  $plans
     *
     * @return list<CheckFinding>
     */
    private function customRules(array $plans): array
    {
        $notes = [];

        foreach ($plans as $plan) {
            $read = $plan->facts === null ? null : $this->policyRead($plan, $plan->facts);

            if ($plan->facts === null || $read === null) {
                continue;
            }

            $texts = $plan->facts->hasBefore ? ['before' => self::MAY_ANSWER_FIRST] : [];

            foreach ($plan->facts->notNaming as $method => $not) {
                if ($not['shape'] === MethodShape::Other) {
                    $texts[(string) $method] = sprintf(self::DOES_NOT_CHECK, $not['key']);
                }
            }

            foreach ($texts as $method => $text) {
                $notes[] = new CheckFinding(CheckType::CustomRule, $read['policy'].'::'.$method, $text, file: $read['file'], model: $plan->model, method: (string) $method);
            }
        }

        return $notes;
    }

    /**
     * The app's policy files that are in force for no model. Left out is each
     * file another finding is about: the policy that is written and not in
     * force, an old file the model's own line names, and the policy at the
     * model's place that could not be made.
     *
     * @param  list<PolicyPlan>  $plans
     *
     * @return list<CheckFinding>
     */
    private function unusedFiles(array $plans): array
    {
        $inForce = $named = [];

        foreach ($plans as $plan) {
            array_push($inForce, ...array_filter([$plan->gave, $plan->facts?->policy], is_string(...)));

            if ($plan->notInForce !== null) {
                // By its class: a plan that could not go ahead names no file.
                $inForce[] = (string) $plan->policy;
            }

            if (self::namesOldFile($plan)) {
                array_push($named, ...($plan->facts->movedFrom ?? []));
            }

            if ($plan->facts?->notMade !== null) {
                $named[] = $this->placeOf($plan->model);
            }
        }

        $files = array_diff($this->owner->unused($inForce), array_filter($named, is_string(...)));

        return array_values(array_map(function (string $file): CheckFinding {
            $relative = $this->layout->relative($file);

            return new CheckFinding(CheckType::UnusedPolicyFile, $relative, self::FOR_NO_MODEL, file: $relative);
        }, $files));
    }

    /**
     * @param  list<RowPlan>  $rowPlans
     *
     * @return list<CheckFinding>
     */
    private function rowNotes(array $rowPlans): array
    {
        $notes = [];

        foreach ($this->reading->of($rowPlans) as $guard => $rows) {
            $guard = (string) $guard;

            foreach ($rows['undeclared'] as $name => $roles) {
                $notes[] = new CheckFinding(CheckType::UndeclaredRow, (string) $name, sprintf(self::DECLARED_BY_NOTHING, $roles, $roles === 1 ? 'role' : 'roles'), self::LIST_THE_KEY, guard: $guard, roles: $roles);
            }

            foreach ($rows['unheld'] as $key) {
                $notes[] = new CheckFinding(CheckType::UnheldKey, $key, self::HELD_BY_NO_ROLE, guard: $guard, roles: 0);
            }
        }

        return $notes;
    }

    /**
     * The policy whose methods the plan's facts describe, and its file from
     * the project's root. Null where nothing is said of methods: no policy
     * answers, it could not be made or read, or it is the package's own role
     * policy.
     *
     * @return array{policy: string, file: string|null}|null
     */
    private function policyRead(PolicyPlan $plan, PolicyFacts $facts): ?array
    {
        if ($facts->gone || $facts->notMade !== null || $facts->notRead !== null) {
            return null;
        }

        if ($plan->notInForce !== null) {
            return ['policy' => (string) $plan->policy, 'file' => $this->fromTheRoot($plan->file)];
        }

        $answers = $facts->isRoleModel
            ? ! self::same((string) $facts->policy, RolePolicy::class)
            : ! in_array($facts->ownership, [null, PolicyOwnership::None, PolicyOwnership::Namesake], true);

        return $answers && $facts->policy !== null ? ['policy' => $facts->policy, 'file' => $this->fromTheRoot($facts->policyFile)] : null;
    }

    /**
     * Who gets in where a policy or a method is missing. Filament lets every
     * panel user in, but on a panel with strict authorization and on the
     * package's own Roles screen, which refuse everyone. Each resource's own
     * panel is asked.
     *
     * @param  list<EntityEntry>  $entries
     */
    private function effect(array $entries): string
    {
        $open = $refused = [];

        foreach ($entries as $entry) {
            $panel = $entry->entity->panel;

            if (is_a($entry->entity->class, RoleResource::class, true) || self::isStrict($panel)) {
                $refused[$panel] = $panel;
            } else {
                $open[$panel] = $panel;
            }
        }

        if ($refused === []) {
            return self::OPEN;
        }

        if ($open === []) {
            return self::REFUSED;
        }

        sort($open, SORT_STRING);
        sort($refused, SORT_STRING);

        return sprintf(self::OPEN_AND_REFUSED, implode(', ', $open), implode(', ', $refused));
    }

    private static function isStrict(string $panel): bool
    {
        try {
            return Filament::getPanel($panel)->isAuthorizationStrict();
        } catch (Throwable) {
            // A panel that cannot be asked counts as one that lets a missing policy pass.
            return false;
        }
    }

    /**
     * Whether the resource declares the ability Laravel calls this method
     * for. The two differ where the ability is written with a dash.
     */
    private function declaresMethod(EntityEntry $entry, string $method): bool
    {
        foreach ($entry->entity->abilities as $ability) {
            if ($this->policyText->methodName($ability) === $method) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the model's line names what an earlier policy left behind. The
     * planner gives no warning where the model gets no new policy, and the
     * line then does not name the file.
     */
    private static function namesOldFile(PolicyPlan $plan): bool
    {
        return $plan->warnings !== [] && $plan->facts?->ownership === PolicyOwnership::None && $plan->notInForce === null;
    }

    /**
     * A planner's sentence cut at its last colon: what is so, and what to do
     * about it, which is empty where it says nothing of that.
     *
     * @return array{0: string, 1: string}
     */
    private static function halves(string $sentence): array
    {
        $sentence = self::tidy($sentence);
        $at = strrpos($sentence, ': ');

        return $at === false ? [$sentence, ''] : [substr($sentence, 0, $at), substr($sentence, $at + 2)];
    }

    /**
     * Where the model's policy would sit in the app, as a full path, or null
     * where no rule says.
     */
    private function placeOf(string $model): ?string
    {
        try {
            return $this->targets->for($model)->file;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<string>
     */
    private static function waitsOf(RegistrationPlan $registration, string $model): array
    {
        foreach ($registration->waiting as $waiting => $phrases) {
            if (self::same((string) $waiting, $model)) {
                return $phrases;
            }
        }

        return [];
    }

    /**
     * The name the generator's command takes for the plan's model.
     */
    private function nameOf(PolicyPlan $plan): string
    {
        return $this->names->shortest($plan->model, $this->registry);
    }

    private function fromTheRoot(?string $file): ?string
    {
        return $file === null ? null : $this->layout->relative($file);
    }

    private static function same(string $one, string $other): bool
    {
        return ModelNames::spelled($one) === ModelNames::spelled($other);
    }

    /**
     * A sentence of someone else's on one line, with no full stop at its end.
     */
    private static function tidy(string $text): string
    {
        return rtrim(Text::oneLine($text), '.');
    }

    /**
     * The findings without a second one that says the same of the same
     * subject on the same guard.
     *
     * @param  list<CheckFinding>  $findings
     *
     * @return list<CheckFinding>
     */
    private static function eachOnce(array $findings): array
    {
        $once = [];

        foreach ($findings as $finding) {
            $once[implode("\0", [$finding->type->value, $finding->subject, $finding->guard ?? '', $finding->text])] ??= $finding;
        }

        return array_values($once);
    }

    /**
     * @return array<string, list<EntityEntry>> each model as it is compared => its resources on every panel
     */
    private function entriesByModel(): array
    {
        $entries = [];

        foreach ($this->registry->entities() as $entry) {
            if ($entry->entity->type === EntityType::Resource && $entry->entity->model !== null) {
                $entries[ModelNames::spelled($entry->entity->model)][] = $entry;
            }
        }

        return $entries;
    }

    /**
     * @return array<string, true> the class of each resource whose model does not exist, as it is compared
     */
    private function resourcesWithoutModel(): array
    {
        $classes = [];

        foreach ($this->registry->entities() as $entry) {
            if ($entry->entity->type === EntityType::Resource && $entry->entity->model === null) {
                $classes[ModelNames::spelled($entry->entity->class)] = true;
            }
        }

        return $classes;
    }

    /**
     * The registry's mistakes, one finding per type and subject. The registry
     * records a mistake once per panel that carries the class, and can record
     * several of one type on one class.
     *
     * @param  list<PolicyPlan>  $plans
     *
     * @return list<CheckFinding>
     */
    private function mistakes(array $plans): array
    {
        $facts = $this->factsByResource($plans);
        $groups = [];

        foreach ($this->registry->findings() as $finding) {
            if (! self::isHalfOfAnError($finding, $facts[ModelNames::spelled($finding->subject)] ?? [])) {
                $groups[$finding->type->value.' '.$finding->subject][] = $finding;
            }
        }

        return array_map($this->joined(...), array_values($groups));
    }

    /**
     * @param  non-empty-list<Finding>  $group
     */
    private function joined(array $group): CheckFinding
    {
        $texts = $waysOut = $panels = [];

        foreach ($group as $finding) {
            $words = $this->texts->ofFinding($finding);
            $texts[] = $words['text'];
            $waysOut[] = $words['wayOut'];

            if ($finding->panel !== null) {
                $panels[] = $finding->panel;
            }
        }

        $panels = array_unique($panels);
        sort($panels, SORT_STRING);

        return new CheckFinding(
            type: CheckType::fromFinding($group[0]->type),
            subject: $group[0]->subject,
            text: implode('; ', array_unique($texts)).(count($panels) > 1 ? ' (on panels '.implode(', ', $panels).')' : ''),
            wayOut: implode('; ', array_unique($waysOut)),
        );
    }

    /**
     * What is claimed twice. The registry lists what has a box. Where a class
     * without one asks for the key as well, one finding names all that claim
     * it, in the place of the registry's own.
     *
     * @return list<CheckFinding>
     */
    private function collisions(): array
    {
        $shared = $this->access->shared();
        $known = array_filter($this->registry->collisions(), static fn (Collision $collision): bool => $collision->type !== CollisionType::SameKey || ! isset($shared[$collision->keys[0]]));

        return array_map(function (Collision $collision): CheckFinding {
            $keys = $collision->keys;

            // Spellings of one key: the finding goes by the one that sorts first, whatever the order they were met in.
            if ($collision->type === CollisionType::CaseOnly) {
                sort($keys, SORT_STRING);
            }

            $words = $this->texts->ofCollision($collision);

            return new CheckFinding(CheckType::fromCollision($collision->type), $keys[0], $words['text'], $words['wayOut']);
        }, [...array_values($known), ...array_values($shared)]);
    }

    /**
     * Whether the registry saw one half of what a plan carries whole: a
     * policy that is gone or cannot be made, or an ability that gets no
     * method because it has no key. The plan's is then the one finding. Where
     * no plan carries it, the registry's stands, so nothing is passed over.
     *
     * @param  list<PolicyFacts>  $facts  of the models of the finding's resource
     */
    private static function isHalfOfAnError(Finding $finding, array $facts): bool
    {
        $isPolicy = $finding->type === FindingType::ClassFailed && ($finding->details['method'] ?? null) === 'policy';
        $isNoKey = $finding->type === FindingType::UnsafeKey && in_array($finding->details['reason'] ?? null, ['empty', 'digits'], true);
        $ability = $finding->details['ability'] ?? null;

        foreach ($facts as $known) {
            if ($isPolicy && ($known->gone || $known->notMade !== null)) {
                return true;
            }

            if ($isNoKey && is_string($ability) && isset($known->noMethod[$ability])) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the plans know of the model of each resource, by the resource's
     * class. A class name is compared in lower case and without a leading
     * backslash, on both sides.
     *
     * @param  list<PolicyPlan>  $plans
     *
     * @return array<string, list<PolicyFacts>>
     */
    private function factsByResource(array $plans): array
    {
        $byModel = [];

        foreach ($plans as $plan) {
            if ($plan->facts !== null) {
                $byModel[ModelNames::spelled($plan->model)][] = $plan->facts;
            }
        }

        $byResource = [];

        foreach ($this->registry->entities() as $entry) {
            if ($entry->entity->type === EntityType::Resource && $entry->entity->model !== null) {
                $byResource[ModelNames::spelled($entry->entity->class)] = $byModel[ModelNames::spelled($entry->entity->model)] ?? [];
            }
        }

        return $byResource;
    }
}

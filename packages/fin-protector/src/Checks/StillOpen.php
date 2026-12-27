<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\ClosingNotice;
use FinityLabs\FinProtector\Generator\ModelNames;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\RegistrationPlan;
use FinityLabs\FinProtector\Generator\RowPlan;

/**
 * What a run of the generator leaves open, in the check's own numbers. The
 * findings are made before the run writes, because the process that wrote
 * cannot see its own new files, and what the run did is held against them.
 *
 * A finding counts as open unless the run settles it: where something is not
 * known, the line names more than a later check finds and never less.
 *
 * @phpstan-type Answer array{checked: bool, inForce: array<string, bool>, notCallable: array<string, list<string>>}
 */
final class StillOpen
{
    private const LEFT = 'Still open: %s, %s. Run php artisan fin-protector:check.';

    private const WOULD_BE_LEFT = 'A run would leave open: %s, %s.';

    public function __construct(private readonly AcceptList $accepted) {}

    /**
     * The errors and warnings a run leaves open: what was found before it,
     * less what the run settles, with the accept list applied. An entry of
     * the list whose finding the run settled names nothing any more, and is
     * the warning a check then has.
     *
     * @param  string  $mode  one of PlanLines' three
     * @param  list<CheckFinding>  $found  from Checker::found(), before the run wrote anything
     * @param  list<PolicyPlan>  $plans  as made in a dry run and in production, as they went in a real run
     * @param  RegistrationPlan  $registration  as made, or as it went
     * @param  list<RowPlan>  $rowPlans  as made in a dry run; after the write in a real run and in production
     * @param  Answer|null  $answer  a real run's reading of the fresh process
     *
     * @return list<CheckFinding>
     */
    public function left(string $mode, array $found, array $plans, RegistrationPlan $registration, array $rowPlans, ?array $answer = null): array
    {
        $byModel = $byGuard = [];

        foreach ($plans as $plan) {
            $byModel[ModelNames::spelled($plan->model)] = $plan;
        }

        foreach ($rowPlans as $rows) {
            $byGuard[$rows->guard] = $rows;
        }

        $left = [];

        foreach ($found as $finding) {
            if ($finding->type === CheckType::NoRow) {
                $finding = self::afterTheRows($mode, $finding, $byGuard[(string) $finding->guard] ?? null);

                if ($finding !== null) {
                    $left[] = $finding;
                }

                continue;
            }

            $plan = $byModel[ModelNames::spelled((string) $finding->model)] ?? null;

            $isSettled = $plan !== null && match ($finding->type) {
                CheckType::NoPolicy, CheckType::PolicyNotInForce => self::comesIntoForce($mode, $plan, $registration, $answer),
                CheckType::NoMethod => self::getsTheMethod($mode, $plan, (string) $finding->method, $answer),
                default => false,
            };

            if (! $isSettled) {
                $left[] = $finding;
            }
        }

        $rowsSkipped = array_filter($rowPlans, static fn (RowPlan $rows): bool => $rows->state !== RowsState::Ready) !== [];

        return $this->accepted->apply($left, $rowsSkipped);
    }

    /**
     * The closing line, or null where neither an error nor a warning is
     * left. What is accepted is not counted.
     *
     * @param  list<CheckFinding>  $left
     */
    public function line(string $mode, array $left): ?string
    {
        $errors = $warnings = 0;

        foreach ($left as $finding) {
            if ($finding->accepted) {
                continue;
            }

            match ($finding->level()) {
                CheckLevel::Error => $errors++,
                CheckLevel::Warning => $warnings++,
                CheckLevel::Note => null,
            };
        }

        if ($errors + $warnings === 0) {
            return null;
        }

        return sprintf(
            $mode === PlanLines::DRY_RUN ? self::WOULD_BE_LEFT : self::LEFT,
            $errors.' '.($errors === 1 ? 'error' : 'errors'),
            $warnings.' '.($warnings === 1 ? 'warning' : 'warnings'),
        );
    }

    /**
     * Whether the model's own policy is in force when the run ends, with
     * every method the run wrote. A dry run goes by the plans, and does not
     * count on a guess of the host's that could not be read. A real run goes
     * by what the fresh process said. In production no file is written.
     *
     * @param  Answer|null  $answer
     */
    private static function comesIntoForce(string $mode, PolicyPlan $plan, RegistrationPlan $registration, ?array $answer): bool
    {
        if ($mode === PlanLines::PRODUCTION) {
            return false;
        }

        if ($mode === PlanLines::DRY_RUN) {
            $isUnread = ClosingNotice::createsAtTarget($plan, $registration)
                && in_array(ModelNames::spelled($plan->model), array_map(ModelNames::spelled(...), $registration->unread), true);

            return ! $isUnread && ClosingNotice::wouldBeInForce($plan, $registration);
        }

        return self::of($answer['inForce'] ?? [], $plan->model) === true && self::notCallable($answer, $plan) === [];
    }

    /**
     * Whether the run adds the method to the policy the finding is about. An
     * ability that can get no method is not on the plan, and a file that
     * could not be written took none.
     *
     * @param  Answer|null  $answer
     */
    private static function getsTheMethod(string $mode, PolicyPlan $plan, string $method, ?array $answer): bool
    {
        if ($mode === PlanLines::PRODUCTION || ! isset($plan->add[$method]) || ! $plan->writes()) {
            return false;
        }

        return $mode === PlanLines::DRY_RUN
            || (($answer['checked'] ?? false) && ! in_array(strtolower($method), array_map(strtolower(...), self::notCallable($answer, $plan)), true));
    }

    /**
     * What is left of a key with no row: nothing where the run made the row
     * or another request had, the row in another spelling the write met, or
     * the finding as it was. It is only found where the guard's rows can be
     * read, so a dry run takes the row for made.
     */
    private static function afterTheRows(string $mode, CheckFinding $finding, ?RowPlan $rows): ?CheckFinding
    {
        if ($mode === PlanLines::DRY_RUN) {
            return null;
        }

        if (in_array($finding->subject, [...$rows->created ?? [], ...$rows->existed ?? []], true)) {
            return null;
        }

        return isset($rows->twins[$finding->subject]) ? $finding->with(type: CheckType::RowInAnotherSpelling) : $finding;
    }

    /**
     * The methods the run wrote for the model that cannot be called, or that
     * nothing is known of.
     *
     * @param  Answer|null  $answer
     *
     * @return list<string>
     */
    private static function notCallable(?array $answer, PolicyPlan $plan): array
    {
        return self::of($answer['notCallable'] ?? [], $plan->model) ?? [];
    }

    /**
     * @template TSaid
     *
     * @param  array<string, TSaid>  $byModel
     *
     * @return TSaid|null
     */
    private static function of(array $byModel, string $model): mixed
    {
        foreach ($byModel as $named => $said) {
            if (ModelNames::spelled((string) $named) === ModelNames::spelled($model)) {
                return $said;
            }
        }

        return null;
    }
}

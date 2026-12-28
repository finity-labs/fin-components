<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use FinityLabs\FinProtector\Data\PolicyReport;
use FinityLabs\FinProtector\Enums\PolicyGap;
use FinityLabs\FinProtector\Enums\PolicyState;
use FinityLabs\FinProtector\Policies\RolePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use PhpToken;
use ReflectionMethod;

/**
 * Reads what a model's policy says about the keys a resource offers. A
 * method covers an ability when its source holds the ability's key as a
 * string. That is a reading of the source and not a proof: a policy that
 * builds the key elsewhere reads as not naming it. The package's own role
 * policy asks for the keys the editor shows, so its source is not read.
 * The method looked for is the one Laravel calls: camel case where the
 * ability has a dash.
 */
final class PolicyInspector
{
    /** @var array<string, list<string>> the strings in a method's source, by "Class::method" */
    private array $strings = [];

    /**
     * @param  class-string|null  $model
     * @param  array<string, string>  $keys  ability => key
     */
    public function inspect(?string $model, array $keys): PolicyReport
    {
        // The test Filament itself uses for "this model has a policy".
        $policy = $model === null ? null : Gate::getPolicyFor($model);

        if (! is_object($policy)) {
            return new PolicyReport(PolicyState::None);
        }

        $gaps = [];

        foreach ($keys as $ability => $key) {
            $method = str_contains($ability, '-') ? Str::camel($ability) : $ability;

            if (! method_exists($policy, $method)) {
                $gaps[$ability] = PolicyGap::MissingMethod;
            } elseif ($policy::class !== RolePolicy::class && ! in_array($key, $this->stringsIn($policy::class, $method), true)) {
                $gaps[$ability] = PolicyGap::KeyNotNamed;
            }
        }

        return new PolicyReport(
            state: $gaps === [] ? PolicyState::Policy : PolicyState::Custom,
            policy: $policy::class,
            gaps: $gaps,
            hasBefore: method_exists($policy, 'before'),
        );
    }

    /**
     * Every string literal in the method, read from the file it is declared
     * in. A method whose source cannot be read has none.
     *
     * @param  class-string  $policy
     *
     * @return list<string>
     */
    private function stringsIn(string $policy, string $method): array
    {
        return $this->strings[$policy.'::'.$method] ??= array_values(array_map(
            MethodSource::literal(...),
            array_filter(MethodSource::of(new ReflectionMethod($policy, $method)), static fn (PhpToken $token): bool => $token->is(T_CONSTANT_ENCAPSED_STRING)),
        ));
    }
}

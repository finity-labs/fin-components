<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use FinityLabs\FinProtector\Data\PolicyReport;
use FinityLabs\FinProtector\Enums\PolicyGap;
use FinityLabs\FinProtector\Enums\PolicyState;
use FinityLabs\FinProtector\Policies\RolePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use ReflectionMethod;
use Throwable;

/**
 * Reads what a model's policy says about the keys a resource offers. A
 * method covers an ability when its source holds the ability's key as a
 * string. That is a reading of the source and not a proof: a policy that
 * builds the key elsewhere reads as not naming it. The package's own role
 * policy asks the registry for the key, so its source is not read. The
 * method looked for is the one Laravel calls: camel case where the ability
 * has a dash.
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
     * Every string literal in the method's own lines, read from the file
     * the method is declared in. A method whose source cannot be read has
     * none.
     *
     * @param  class-string  $policy
     *
     * @return list<string>
     */
    private function stringsIn(string $policy, string $method): array
    {
        return $this->strings[$policy.'::'.$method] ??= (function () use ($policy, $method): array {
            try {
                $reflection = new ReflectionMethod($policy, $method);
                $file = $reflection->getFileName();
                $lines = is_string($file) && is_file($file) ? file($file) : false;

                if ($lines === false || $reflection->getStartLine() === false) {
                    return [];
                }

                $source = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
                $strings = [];

                foreach (token_get_all('<?php '.$source) as $token) {
                    if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
                        $strings[] = stripcslashes(substr($token[1], 1, -1));
                    }
                }

                return $strings;
            } catch (Throwable) {
                return [];
            }
        })();
    }
}

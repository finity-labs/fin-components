<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\FindingType;
use Illuminate\Contracts\Container\Container;
use Throwable;

/**
 * The classes an app can put in place of the package's own, from the four
 * names under resolvers in the config.
 */
final class HostResolver
{
    public function __construct(
        private readonly Container $container,
    ) {}

    /**
     * One of the four replaceable classes: the host's when the config names
     * one that fits the contract, else the package's own.
     *
     * @template TContract of object
     *
     * @param  class-string<TContract>  $contract
     * @param  class-string<TContract>  $default
     * @param  list<Finding>  $findings
     *
     * @return TContract
     */
    public function make(string $name, string $contract, string $default, array &$findings): object
    {
        $class = config('fin-protector.resolvers.'.$name);

        if ($class === null) {
            return $this->container->make($default);
        }

        $message = null;

        try {
            $instance = is_string($class) && class_exists($class) && is_a($class, $contract, true) ? $this->container->make($class) : null;
        } catch (Throwable $exception) {
            $instance = null;
            $message = $exception->getMessage();
        }

        if ($instance instanceof $contract) {
            return $instance;
        }

        $findings[] = new Finding(FindingType::ResolverFailed, 'resolvers.'.$name, [
            'class' => is_string($class) ? $class : get_debug_type($class),
            'expected' => $contract,
            'message' => $message,
        ]);

        return $this->container->make($default);
    }
}

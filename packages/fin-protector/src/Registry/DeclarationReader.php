<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Data\Declaration;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Support\Text;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

/**
 * Reads what one class declares, from its attribute and its static methods,
 * and what one overrides entry in the config says. Collects mistakes and
 * never throws.
 *
 * The attribute is read as written, by name and by its raw arguments. The
 * reader never builds the attribute object, so a class that carries it needs
 * nothing from this package to load.
 */
final class DeclarationReader
{
    /** The attribute's arguments in constructor order, which is also the order positional arguments map to. */
    private const FIELDS = ['add', 'only', 'except', 'group', 'label', 'description', 'key', 'keys'];

    private const LISTS = ['add', 'only', 'except', 'keys'];

    /** @var list<Finding> */
    private array $findings = [];

    /**
     * @param  class-string  $class
     *
     * @return array{0: Declaration, 1: list<Finding>}
     */
    public function fromClass(string $class): array
    {
        $this->findings = [];

        // Asked first, so that a name that does not load is recorded here and not thrown from reflection.
        try {
            $loads = class_exists($class);
            $message = 'Class "'.$class.'" not found';
        } catch (Throwable $exception) {
            $loads = false;
            $message = $exception->getMessage();
        }

        if (! $loads) {
            return [new Declaration, [new Finding(FindingType::ClassFailed, $class, ['method' => null, 'message' => $message])]];
        }

        [$hasAttribute, $fields] = $this->readAttribute($class);
        $hasMethod = false;

        foreach (self::FIELDS as $field) {
            $method = 'getPermission'.ucfirst($field);

            if (! method_exists($class, $method)) {
                continue;
            }

            $hasMethod = true;
            $reflection = new ReflectionMethod($class, $method);

            $reason = match (true) {
                ! $reflection->isStatic() => 'not static',
                ! $reflection->isPublic() => 'not public',
                $reflection->isAbstract() => 'abstract',
                $reflection->getNumberOfRequiredParameters() > 0 => 'requires parameters',
                default => null,
            };

            if ($reason !== null) {
                $this->findings[] = new Finding(FindingType::MethodNotCallable, $class, ['method' => $method, 'reason' => $reason]);

                continue;
            }

            try {
                $value = $class::{$method}();
            } catch (Throwable $exception) {
                $this->findings[] = new Finding(FindingType::MethodFailed, $class, ['method' => $method, 'message' => $exception->getMessage()]);

                continue;
            }

            // The method wins over the attribute, field by field, a null answer included.
            $fields[$field] = $value;
        }

        return [$this->build($class, $fields, $hasAttribute || $hasMethod, 'class'), $this->findings];
    }

    /**
     * One entry under overrides in the config. Naming the class there is a
     * declaration by itself, whatever the entry holds.
     *
     * @param  class-string  $class
     *
     * @return array{0: Declaration, 1: list<Finding>}
     */
    public function fromOverride(string $class, mixed $entry): array
    {
        $this->findings = [];

        if (! is_array($entry)) {
            $this->findings[] = new Finding(FindingType::InvalidValue, $class, ['layer' => 'config', 'field' => null, 'expected' => 'array']);

            return [new Declaration(declared: true), $this->findings];
        }

        $fields = [];

        foreach ($entry as $name => $value) {
            if (! in_array($name, self::FIELDS, true)) {
                $this->findings[] = new Finding(FindingType::UnknownArgument, $class, ['layer' => 'config', 'argument' => $name]);

                continue;
            }

            $fields[$name] = $value;
        }

        return [$this->build($class, $fields, true, 'config'), $this->findings];
    }

    /**
     * The nearest class in the chain that carries the attribute is the one
     * read, whole. PHP does not inherit attributes, so the chain is walked
     * here.
     *
     * @param  class-string  $class
     *
     * @return array{0: bool, 1: array<string, mixed>}
     */
    private function readAttribute(string $class): array
    {
        for ($reflection = new ReflectionClass($class); $reflection !== false; $reflection = $reflection->getParentClass()) {
            $attributes = $reflection->getAttributes(Permissions::class);

            if ($attributes === []) {
                continue;
            }

            if (count($attributes) > 1) {
                $this->findings[] = new Finding(FindingType::RepeatedAttribute, $class, ['on' => $reflection->getName()]);
            }

            try {
                $arguments = $attributes[0]->getArguments();
            } catch (Throwable $exception) {
                $this->findings[] = new Finding(FindingType::UnreadableAttribute, $class, ['on' => $reflection->getName(), 'message' => $exception->getMessage()]);

                return [true, []];
            }

            $fields = [];

            foreach ($arguments as $name => $value) {
                $name = is_int($name) ? (self::FIELDS[$name] ?? $name) : $name;

                if (! in_array($name, self::FIELDS, true)) {
                    $this->findings[] = new Finding(FindingType::UnknownArgument, $class, ['layer' => 'class', 'argument' => $name]);

                    continue;
                }

                $fields[$name] = $value;
            }

            return [true, $fields];
        }

        return [false, []];
    }

    /**
     * Checks each value and drops what fails, so one bad field costs only
     * itself. A null value means the field was not given.
     *
     * @param  class-string  $class
     * @param  array<string, mixed>  $fields
     */
    private function build(string $class, array $fields, bool $declared, string $layer): Declaration
    {
        $clean = [];

        foreach ($fields as $name => $value) {
            if ($value === null) {
                continue;
            }

            $isList = in_array($name, self::LISTS, true);

            if ($isList ? ! is_array($value) : ! is_string($value)) {
                $this->findings[] = new Finding(FindingType::InvalidValue, $class, ['layer' => $layer, 'field' => $name, 'expected' => $isList ? 'array' : 'string']);

                continue;
            }

            // A pinned key that is empty or made only of blanks would leave each key as the bare name of its ability. The pin is dropped, and the keys are built.
            if ($name === 'key' && trim($value) === '') {
                $this->findings[] = new Finding(FindingType::InvalidValue, $class, ['layer' => $layer, 'field' => 'key', 'expected' => 'a key that is not blank']);

                continue;
            }

            $clean[$name] = match ($name) {
                'add' => $this->abilityLabels($class, $value, $layer),
                'only', 'except' => $this->abilityNames($class, $name, $value, $layer),
                'keys' => $this->exactKeys($class, $value, $layer),
                default => $value,
            };
        }

        return new Declaration($declared, ...$clean);
    }

    /**
     * add: ['publish', 'export' => 'Export posts'] becomes
     * ['publish' => null, 'export' => 'Export posts'].
     *
     * @param  array<int|string, mixed>  $value
     *
     * @return array<string, ?string>
     */
    private function abilityLabels(string $class, array $value, string $layer): array
    {
        $abilities = [];

        foreach ($value as $key => $item) {
            [$ability, $label] = is_int($key) ? [$item, null] : [$key, $item];

            // A name made only of digits would come back out of the array as a number, and one made only of blanks would end a key in a blank.
            if (! is_string($ability) || trim($ability) === '' || Text::isNumber($ability) || ($label !== null && ! is_string($label))) {
                $this->findings[] = new Finding(FindingType::InvalidValue, $class, ['layer' => $layer, 'field' => 'add', 'expected' => 'ability or ability => label']);

                continue;
            }

            $abilities[$ability] = $label;
        }

        return $abilities;
    }

    /**
     * @param  array<int|string, mixed>  $value
     *
     * @return list<string>
     */
    private function abilityNames(string $class, string $field, array $value, string $layer): array
    {
        $abilities = [];

        foreach ($value as $item) {
            if (! is_string($item) || trim($item) === '') {
                $this->findings[] = new Finding(FindingType::InvalidValue, $class, ['layer' => $layer, 'field' => $field, 'expected' => 'list of abilities']);

                continue;
            }

            $abilities[] = $item;
        }

        return $abilities;
    }

    /**
     * keys: ['view' => 'view-audit-log']. An entry that is not ability =>
     * key is recorded and left out.
     *
     * @param  array<int|string, mixed>  $value
     *
     * @return array<string, string>
     */
    private function exactKeys(string $class, array $value, string $layer): array
    {
        $keys = [];

        foreach ($value as $ability => $key) {
            if (! is_string($ability) || trim($ability) === '' || ! is_string($key) || trim($key) === '') {
                $this->findings[] = new Finding(FindingType::InvalidValue, $class, ['layer' => $layer, 'field' => 'keys', 'expected' => 'ability => key']);

                continue;
            }

            $keys[$ability] = $key;
        }

        return $keys;
    }
}

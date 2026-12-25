<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Str;
use LogicException;

/**
 * The text of a policy the generator writes: one method, and a new file.
 *
 * This text is the generator's whole contract with Laravel and Filament. A
 * method carries the name Laravel's Gate calls for the ability and takes
 * the parameters Filament's resource helpers and the Gate hand over.
 * Filament reads a method it cannot find as "allowed", so a wrong name or a
 * wrong parameter list opens what the method was written to close. The body
 * asks the acting user for one key and nothing else.
 *
 * The acting user is $authUser in every method, whatever its type, so the
 * record of a user model's own policy can be $user:
 * view(AuthUser $authUser, User $user).
 *
 * The file is the policy a developer would write by hand: a plain class
 * with no parent and no trait, no strict types line and no docblock. It
 * names nothing of this package, so it keeps working without it.
 */
final class PolicyText
{
    /**
     * How Filament's resource helpers ask each of its twelve abilities: with
     * the model's class alone, or with a record. Any other ability can be
     * asked either way and gets an optional record.
     */
    private const ASKED_WITH = [
        'class' => ['viewAny', 'create', 'deleteAny', 'forceDeleteAny', 'restoreAny', 'reorder'],
        'record' => ['view', 'update', 'delete', 'forceDelete', 'restore', 'replicate'],
    ];

    private const IDENTIFIER = '/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$/';

    /**
     * The acting user's variable, without the dollar sign.
     */
    private const ACTING_USER = 'authUser';

    /**
     * The name Laravel's base user class is imported under.
     */
    private const BASE_USER_ALIAS = 'AuthUser';

    /**
     * The method Laravel calls for the ability: the ability itself, in camel
     * case where it has a dash. Null where that is no method name of a
     * policy: no PHP identifier, two leading underscores, or before, which
     * Laravel asks ahead of every ability.
     */
    public function methodName(string $ability): ?string
    {
        $name = str_contains($ability, '-') ? Str::camel($ability) : $ability;

        if (preg_match(self::IDENTIFIER, $name) !== 1 || strtolower($name) === 'before' || str_starts_with($name, '__')) {
            return null;
        }

        return $name;
    }

    /**
     * The record's variable, without the dollar sign: the model's short name
     * in camel case, so 'user' for a user model. It is 'model' where that
     * would be the acting user's own variable, PHP's own 'this', or no name
     * at all.
     */
    public function recordVariable(string $model): string
    {
        $name = Str::camel(self::short($model));

        return in_array($name, [self::ACTING_USER, 'this'], true) || preg_match(self::IDENTIFIER, $name) !== 1 ? 'model' : $name;
    }

    /**
     * The name the acting user's class is imported under: AuthUser for
     * Laravel's base user class, which leaves the short name User to a user
     * model, and the class's own short name for any other class.
     */
    public function userAlias(string $userClass): string
    {
        $userClass = ltrim($userClass, '\\');

        return strcasecmp($userClass, BaseUser::class) === 0 ? self::BASE_USER_ALIAS : self::short($userClass);
    }

    /**
     * One method, with "\n" line ends and four blanks a level, starting at
     * column 0 and with no line end after its closing brace. The two types
     * are written as given: a short name, an alias, or a full name with its
     * leading backslash. The acting user is $authUser whatever its type, and
     * the key is asked of it alone. Every statement stands on one line, so
     * the text can be indented line by line.
     *
     * @throws LogicException where the ability has no method name: ask methodName() first
     */
    public function method(string $ability, string $key, string $userType, string $modelType, string $record): string
    {
        $name = $this->methodName($ability) ?? throw new LogicException("{$ability} cannot be a method name");

        $user = '$'.self::ACTING_USER;

        $parameters = match (true) {
            in_array($ability, self::ASKED_WITH['class'], true) => "{$userType} {$user}",
            in_array($ability, self::ASKED_WITH['record'], true) => "{$userType} {$user}, {$modelType} \${$record}",
            default => "{$userType} {$user}, ?{$modelType} \${$record} = null",
        };

        return "public function {$name}({$parameters}): bool\n{\n    return {$user}->can(".self::literal($key).");\n}";
    }

    /**
     * A new file. The acting user's class is imported under the name
     * userAlias() gives, and the model under its short name. A class whose
     * name already stands for another class in the file is written in full:
     * the policy's own name comes first, then the acting user's. A model that
     * is the acting user's class is written by that class's name, with the
     * one import.
     *
     * @param  array<string, string>  $keys  ability => key, in the order the methods are to stand in; every ability in it has a method name
     *
     * @throws LogicException where an ability has no method name
     */
    public function newFile(string $policyClass, string $model, string $userClass, array $keys): string
    {
        [$policyClass, $model, $userClass] = [ltrim($policyClass, '\\'), ltrim($model, '\\'), ltrim($userClass, '\\')];

        $short = self::short($policyClass);
        $namespace = substr($policyClass, 0, max(0, strlen($policyClass) - strlen($short) - 1));

        // A name stands for one class in a file, whatever its case: the policy's own first, then the acting user's.
        $names = [strtolower($short) => $policyClass];
        $imports = [];
        $types = [];

        foreach ([[$userClass, $this->userAlias($userClass)], [$model, self::short($model)]] as [$class, $name]) {
            if (isset($types[strtolower($class)])) {
                continue;
            }

            $holder = $names[strtolower($name)] ??= $class;

            if (strtolower($holder) !== strtolower($class)) {
                $types[strtolower($class)] = '\\'.$class;

                continue;
            }

            $types[strtolower($class)] = $holder === $policyClass ? $short : $name;

            // In a file with no namespace, PHP warns about the import of a class that has none either.
            if ($holder !== $policyClass && ($namespace !== '' || str_contains($class, '\\'))) {
                $imports[] = [$class, $name === self::short($class) ? $class : "{$class} as {$name}"];
            }
        }

        // As a formatter sorts them: by the class and not by its alias, without regard to case, a namespace before a longer name.
        usort($imports, static fn (array $a, array $b): int => strcasecmp(str_replace('\\', ' ', $a[0]), str_replace('\\', ' ', $b[0])));

        $record = $this->recordVariable($model);
        $methods = [];

        foreach ($keys as $ability => $key) {
            $methods[] = (string) preg_replace('/^(?=.)/m', '    ', $this->method((string) $ability, $key, $types[strtolower($userClass)], $types[strtolower($model)], $record));
        }

        return "<?php\n\n"
            .($namespace === '' ? '' : "namespace {$namespace};\n\n")
            .implode('', array_map(static fn (array $import): string => "use {$import[1]};\n", $imports))
            .($imports === [] ? '' : "\n")
            ."class {$short}\n{\n"
            .implode("\n\n", $methods)
            .($methods === [] ? '' : "\n")
            ."}\n";
    }

    /**
     * The key as one PHP string literal on one line, written by PHP's own
     * export. A key with a line break or a null byte is the exception: the
     * export would break the line inside the quotes, or write three
     * literals, so such a key goes into double quotes with those bytes
     * escaped.
     */
    private static function literal(string $key): string
    {
        if (preg_match('/[\x00\r\n]/', $key) !== 1) {
            return var_export($key, true);
        }

        return '"'.addcslashes($key, "\0\r\n\\\"\$").'"';
    }

    private static function short(string $class): string
    {
        return substr($class, (int) strrpos('\\'.$class, '\\'));
    }
}

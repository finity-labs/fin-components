<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use Composer\Autoload\ClassLoader;
use FilesystemIterator;
use FinityLabs\FinProtector\Enums\PolicyOwnership;
use FinityLabs\FinProtector\Files\PhpFile;
use Illuminate\Support\Facades\Gate;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Throwable;

/**
 * Says whose policy the Gate gives for a model: none, the model's own, the
 * old policy of a moved model that still answers, a namesake's, a parent's,
 * or one that is shared or unrelated. And finds the policy file a moved
 * model left behind.
 *
 * It asks the Gate what is registered and reads names, and it does not
 * rebuild the places Laravel looks in, because a host can replace that rule
 * with one of its own. The class the Gate gives for a model is the caller's
 * to ask, once, and to hand in.
 *
 * It never loads a policy class: a policy file is read as text. It writes
 * nothing.
 */
final class PolicyOwner
{
    /**
     * Laravel's attribute that names a model's policy. Read by this name,
     * so nothing is asked of a Laravel that has no such class.
     */
    private const ATTRIBUTE = 'Illuminate\\Database\\Eloquent\\Attributes\\UsePolicy';

    /** @var array<string, list<string>>|null the policy files of the app's source folders by file name, each list in path order */
    private ?array $listing = null;

    public function __construct(private readonly HostLayout $layout) {}

    /**
     * Whose policy it is, for one model. The rows are tried in this order,
     * and the first that fits answers: no policy; registered for more than
     * one class; registered for the model alone; registered for one other
     * class, a parent or not; named by the model's attribute, or by a
     * parent's; the target; named after the model beside or below it; named
     * for another model that exists; named like the model's, for no model
     * that exists; anything else.
     *
     * @param  string  $model  the model's class
     * @param  string|null  $policy  the class the Gate gives for the model, or null
     */
    public function of(string $model, ?string $policy, PolicyTarget $target): PolicyOwnership
    {
        if ($policy === null) {
            return PolicyOwnership::None;
        }

        $model = ltrim($model, '\\');
        $policy = ltrim($policy, '\\');

        $for = $this->registeredFor($policy);

        if (count($for) > 1) {
            return PolicyOwnership::Shared;
        }

        if ($for !== []) {
            if (self::same($for[0], $model)) {
                return PolicyOwnership::Own;
            }

            return self::isBelow($model, $for[0]) ? PolicyOwnership::Parent : PolicyOwnership::Namesake;
        }

        $byAttribute = self::byAttribute($model, $policy);

        if ($byAttribute !== null) {
            return $byAttribute;
        }

        if ($target->class !== null && self::same($target->class, $policy)) {
            return PolicyOwnership::Own;
        }

        if (self::namedAfter($model, $policy)) {
            return PolicyOwnership::Own;
        }

        $named = $this->namedFor($policy);

        if ($named !== null && ! self::same($named, $model)) {
            return PolicyOwnership::Namesake;
        }

        if ($named === null && self::same(self::split($policy)[1], self::split($model)[1].'Policy')) {
            return PolicyOwnership::StillAnswering;
        }

        return PolicyOwnership::Shared;
    }

    /**
     * Every model's ownership: of() for each, and then what one model alone
     * cannot show. A class that is the own or the still-answering policy of
     * more than one of the models is Shared for each of them. A class that
     * is one model's own and another's namesake or parent stays as it is:
     * it is never edited for the other.
     *
     * @param  array<string, string|null>  $policies  model => the class the Gate gives for it, for every resource model
     * @param  array<string, PolicyTarget>  $targets  model => its target
     *
     * @return array<string, PolicyOwnership> by model, in the order given
     */
    public function among(array $policies, array $targets): array
    {
        $ownerships = [];
        $answered = [];

        foreach ($policies as $model => $policy) {
            $ownership = $this->of($model, $policy, $targets[$model] ?? new PolicyTarget(null, null, null));
            $ownerships[$model] = $ownership;

            if ($policy !== null && in_array($ownership, [PolicyOwnership::Own, PolicyOwnership::StillAnswering], true)) {
                $answered[strtolower(ltrim($policy, '\\'))][] = $model;
            }
        }

        foreach ($answered as $models) {
            if (count($models) < 2) {
                continue;
            }

            foreach ($models as $model) {
                $ownerships[$model] = PolicyOwnership::Shared;
            }
        }

        return $ownerships;
    }

    /**
     * The policy file a moved model left behind, absolute, or null. Asked
     * only where the Gate gives nothing for the model.
     *
     * It is a file named for the model's short name, with a folder named
     * Policies above it in one of the app's own source folders, other than
     * the target's own file, whose class is registered nowhere and is named
     * for no model that exists. The source folders are listed once for
     * this object, and only file names are read for the listing.
     *
     * @param  string  $model  the model's class
     */
    public function leftBehind(string $model, PolicyTarget $target): ?string
    {
        $files = $this->listing()[self::split(ltrim($model, '\\'))[1].'Policy.php'] ?? [];

        if ($files === []) {
            return null;
        }

        $own = $target->file === null ? null : $this->layout->real($target->file);
        $registered = [];

        foreach (Gate::policies() as $policy) {
            if (is_string($policy)) {
                $registered[strtolower(ltrim($policy, '\\'))] = true;
            }
        }

        foreach ($files as $file) {
            if ($own !== null && $this->layout->real($file) === $own) {
                continue;
            }

            // A link to a folder is not entered by the walk, and so is listed under its name: it is no file.
            $code = is_file($file) && is_readable($file) ? file_get_contents($file) : false;
            $read = is_string($code) ? PhpFile::read($code) : null;

            if (! $read instanceof PhpFile) {
                continue;
            }

            foreach ($read->classes() as $class) {
                if (! isset($registered[strtolower($class)]) && $this->namedFor($class) === null) {
                    return $file;
                }
            }
        }

        return null;
    }

    /**
     * The model a policy class is named for, where one exists: Policy taken
     * off its name, and its last Policies segment turned into Models, or
     * dropped. A policy with no Policies segment is named for the class
     * beside it. The policy itself is not loaded.
     */
    public function namedFor(string $policy): ?string
    {
        [$namespace, $short] = self::split(ltrim($policy, '\\'));

        if (strlen($short) <= 6 || ! str_ends_with($short, 'Policy')) {
            return null;
        }

        $name = substr($short, 0, -6);
        $segments = $namespace === '' ? [] : explode('\\', $namespace);
        $places = array_keys($segments, 'Policies', true);
        $candidates = [];

        if ($places === []) {
            $candidates[] = [...$segments, $name];
        } else {
            $at = end($places);

            $turned = $segments;
            $turned[$at] = 'Models';
            $candidates[] = [...$turned, $name];

            $dropped = $segments;
            array_splice($dropped, $at, 1);
            $candidates[] = [...$dropped, $name];
        }

        foreach ($candidates as $candidate) {
            $class = implode('\\', $candidate);

            if (self::exists($class)) {
                return $class;
            }
        }

        return null;
    }

    /**
     * Every class the Gate holds the policy for.
     *
     * @return list<string>
     */
    private function registeredFor(string $policy): array
    {
        $for = [];

        foreach (Gate::policies() as $class => $registered) {
            if (is_string($registered) && self::same($registered, $policy)) {
                $for[] = ltrim((string) $class, '\\');
            }
        }

        return $for;
    }

    /**
     * Own where the model's own attribute names the policy, Parent where
     * the model carries none and a parent class's attribute names it, else
     * null. An attribute on the model that names another class decides
     * nothing, and neither does a parent's then.
     */
    private static function byAttribute(string $model, string $policy): ?PolicyOwnership
    {
        try {
            if (! class_exists($model)) {
                return null;
            }

            $class = new ReflectionClass($model);
        } catch (Throwable) {
            return null;
        }

        $named = self::attributeOn($class);

        if ($named !== null) {
            return self::same($named, $policy) ? PolicyOwnership::Own : null;
        }

        while (($class = $class->getParentClass()) !== false) {
            $named = self::attributeOn($class);

            if ($named !== null && self::same($named, $policy)) {
                return PolicyOwnership::Parent;
            }
        }

        return null;
    }

    /**
     * The class the policy attribute written on this very class names, or
     * null. The attribute is never built: its name and its first argument
     * are read.
     *
     * @param  ReflectionClass<object>  $class
     */
    private static function attributeOn(ReflectionClass $class): ?string
    {
        foreach ($class->getAttributes() as $attribute) {
            if (strcasecmp($attribute->getName(), self::ATTRIBUTE) !== 0) {
                continue;
            }

            try {
                $arguments = $attribute->getArguments();
            } catch (Throwable) {
                return null;
            }

            $named = $arguments[0] ?? $arguments['class'] ?? null;

            return is_string($named) ? ltrim($named, '\\') : null;
        }

        return null;
    }

    /**
     * Whether a policy has the model's name and sits where the model is: in
     * the model's namespace or below it, or in that namespace with a
     * Policies segment put after one of its Models segments.
     */
    private static function namedAfter(string $model, string $policy): bool
    {
        [$modelNamespace, $modelShort] = self::split($model);
        [$policyNamespace, $policyShort] = self::split($policy);

        if (! self::same($policyShort, $modelShort.'Policy')) {
            return false;
        }

        if ($modelNamespace === '' ? $policyNamespace === '' : str_starts_with(strtolower($policyNamespace).'\\', strtolower($modelNamespace).'\\')) {
            return true;
        }

        $segments = $modelNamespace === '' ? [] : explode('\\', $modelNamespace);

        foreach (array_keys($segments, 'Models', true) as $at) {
            $withPolicies = $segments;
            array_splice($withPolicies, $at + 1, 0, 'Policies');

            if (self::same($policyNamespace, implode('\\', $withPolicies))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The policy files of the app's own source folders, by file name: every
     * file named *Policy.php with a folder named Policies above it inside
     * its source folder. Listed once, and kept.
     *
     * @return array<string, list<string>>
     */
    private function listing(): array
    {
        if ($this->listing !== null) {
            return $this->listing;
        }

        $files = [];

        foreach ($this->sourceFolders() as $folder) {
            foreach ($this->policyFilesUnder($folder) as $file) {
                $files[] = $file;
            }
        }

        sort($files, SORT_STRING);

        $listing = [];

        foreach ($files as $file) {
            $listing[basename($file)][] = $file;
        }

        return $this->listing = $listing;
    }

    /**
     * The app's own source folders: the app folder, and every other folder
     * a registered Composer loader maps a namespace to that lies inside the
     * project and under no vendor folder. A folder inside one that is
     * listed already is not listed again.
     *
     * @return list<string>
     */
    private function sourceFolders(): array
    {
        $folders = [$this->layout->real($this->layout->appPath) => true];

        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            foreach ($loader->getPrefixesPsr4() as $mapped) {
                foreach ($mapped as $folder) {
                    if ($this->layout->inProject($folder) && ! $this->layout->inVendor($folder)) {
                        $folders[$this->layout->real($folder)] = true;
                    }
                }
            }
        }

        $folders = array_keys($folders);

        // A folder sorts before every folder inside it.
        sort($folders, SORT_STRING);

        $kept = [];

        foreach ($folders as $folder) {
            foreach ($kept as $above) {
                if (str_starts_with($folder.'/', rtrim($above, '/').'/')) {
                    continue 2;
                }
            }

            $kept[] = $folder;
        }

        return $kept;
    }

    /**
     * Walks one source folder by names alone. It never enters a folder
     * named vendor or node_modules or a folder whose name begins with a
     * dot. It never enters a link either: the iterator follows none unless
     * it is told to. A folder that is not there, or that cannot be read,
     * lists nothing.
     *
     * @return list<string>
     */
    private function policyFilesUnder(string $folder): array
    {
        $found = [];

        try {
            $items = new RecursiveIteratorIterator(
                new RecursiveCallbackFilterIterator(
                    new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
                    static function (SplFileInfo $item): bool {
                        $name = $item->getFilename();

                        if ($item->isDir()) {
                            return $name !== 'vendor' && $name !== 'node_modules' && ! str_starts_with($name, '.');
                        }

                        return str_ends_with($name, 'Policy.php');
                    },
                ),
                RecursiveIteratorIterator::LEAVES_ONLY,
                RecursiveIteratorIterator::CATCH_GET_CHILD,
            );

            /** @var SplFileInfo $item */
            foreach ($items as $item) {
                if (str_contains(substr($item->getPath(), strlen($folder)).'/', '/Policies/')) {
                    $found[] = $item->getPathname();
                }
            }
        } catch (Throwable) {
            // What was found before the folder could not be read stands.
        }

        return $found;
    }

    /**
     * Whether a model is a subclass of a class, as the Gate asks it.
     */
    private static function isBelow(string $model, string $class): bool
    {
        try {
            return is_subclass_of($model, $class);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether a class is there. A class whose file fails while it loads
     * counts as there: its file names it.
     */
    private static function exists(string $class): bool
    {
        try {
            return class_exists($class);
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * Two class names, or two parts of one, that PHP takes for the same.
     */
    private static function same(string $one, string $other): bool
    {
        return strcasecmp(ltrim($one, '\\'), ltrim($other, '\\')) === 0;
    }

    /**
     * A class name as its namespace and its short name.
     *
     * @return array{0: string, 1: string}
     */
    private static function split(string $class): array
    {
        $cut = strrpos($class, '\\');

        return $cut === false ? ['', $class] : [substr($class, 0, $cut), substr($class, $cut + 1)];
    }
}

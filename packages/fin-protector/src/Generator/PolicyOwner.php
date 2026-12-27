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
 * one that is shared, or one that no rule can place. And finds the policy
 * files left behind for a model, and says whose policy such a file is.
 *
 * It asks the Gate what is registered and reads names, and it does not
 * rebuild the places Laravel looks in, because a host can replace that rule
 * with one of its own. The class the Gate gives for a model is the caller's
 * to ask, once, and to hand in.
 *
 * It never loads a policy class: a policy file is read as text. One question
 * is the exception: unused() asks the Gate for the policy of a model that a
 * file is named for, and the Gate loads and makes it. It writes nothing.
 */
final class PolicyOwner
{
    /**
     * What takes() says of a policy file: every record its methods are
     * typed for is the model.
     */
    public const TAKES = 'takes';

    /**
     * Some method of the file is typed for another class.
     */
    public const ANOTHER = 'another';

    /**
     * No method of the file is typed for a class, or the file cannot be
     * read.
     */
    public const UNTOLD = 'untold';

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
     * that exists. A class that fits none of them is Unplaced: one model
     * alone cannot show whether it answers for another too, which among()
     * can.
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

        return PolicyOwnership::Unplaced;
    }

    /**
     * Every model's ownership: of() for each, and then what one model alone
     * cannot show. A class that is the own or the still-answering policy of
     * more than one of the models is Shared for each of them. A class that
     * is one model's own and another's namesake or parent stays as it is:
     * it is never edited for the other.
     *
     * A class that no rule places stays Unplaced only where the Gate gives
     * it for that one model among the models handed in. Where it is also
     * the class given for another of them, whatever that other's ownership,
     * it is Shared for the model no rule placed it for, and the other's
     * answer is not touched.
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
        $given = [];

        foreach ($policies as $model => $policy) {
            $ownership = $this->of($model, $policy, $targets[$model] ?? new PolicyTarget(null, null, null));
            $ownerships[$model] = $ownership;

            if ($policy === null) {
                continue;
            }

            $class = strtolower(ltrim($policy, '\\'));
            $given[$class] = ($given[$class] ?? 0) + 1;

            if (in_array($ownership, [PolicyOwnership::Own, PolicyOwnership::StillAnswering], true)) {
                $answered[$class][] = $model;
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

        foreach ($ownerships as $model => $ownership) {
            if ($ownership === PolicyOwnership::Unplaced && $given[strtolower(ltrim((string) $policies[$model], '\\'))] > 1) {
                $ownerships[$model] = PolicyOwnership::Shared;
            }
        }

        return $ownerships;
    }

    /**
     * The policy file a moved model left behind, absolute, or null: the
     * first of leftBehindAll(). Asked only where the Gate gives nothing for
     * the model.
     *
     * @param  string  $model  the model's class
     */
    public function leftBehind(string $model, PolicyTarget $target): ?string
    {
        return $this->leftBehindAll($model, $target)[0] ?? null;
    }

    /**
     * Every policy file left behind for a model, absolute, in path order.
     *
     * Each is a file named for the model's short name, with a folder named
     * Policies above it in one of the app's own source folders, other than
     * the target's own file, that holds a class which is registered nowhere
     * and is named for no model that exists. The source folders are listed
     * once for this object, and only file names are read for the listing.
     *
     * @param  string  $model  the model's class
     *
     * @return list<string>
     */
    public function leftBehindAll(string $model, PolicyTarget $target): array
    {
        $files = $this->listing()[self::split(ltrim($model, '\\'))[1].'Policy.php'] ?? [];

        if ($files === []) {
            return [];
        }

        $own = $target->file === null ? null : $this->layout->real($target->file);
        $left = [];

        foreach ($files as $file) {
            if ($own !== null && $this->layout->real($file) === $own) {
                continue;
            }

            if ($this->unclaimedIn($file) !== []) {
                $left[] = $file;
            }
        }

        return $left;
    }

    /**
     * The class a file left behind holds for the model: the one named for
     * the model's short name, as the file is, among its classes that are
     * registered nowhere and named for no model that exists. Null where
     * the file holds no such class. Only a class named as its file is can
     * be found by PHP when Laravel asks for it.
     *
     * @param  string  $model  the model's class
     */
    public function classLeftIn(string $file, string $model): ?string
    {
        $short = self::split(ltrim($model, '\\'))[1].'Policy';

        foreach ($this->unclaimedIn($file) as $class) {
            if (self::same(self::split($class)[1], $short)) {
                return $class;
            }
        }

        return null;
    }

    /**
     * Whose policy a file's class is, told by what its own methods take.
     * Over every public method of the class that is not static, the classes
     * its second parameter is typed as are read: the record. Where none is
     * typed as a class, nothing is told. Where each such class is the
     * model, the policy is the model's. Else it is another's, or more than
     * one model's. A file that cannot be read, or that holds no such class,
     * tells nothing.
     *
     * The file is read as text, and the policy is not loaded to find out.
     *
     * @param  string  $policy  the class to read in the file
     * @param  string  $model  the model's class
     *
     * @return self::TAKES|self::ANOTHER|self::UNTOLD
     */
    public function takes(string $file, string $policy, string $model): string
    {
        $read = self::readAsText($file);
        $map = $read === null ? null : $read->find($policy);

        if ($read === null || ! is_array($map)) {
            return self::UNTOLD;
        }

        $told = false;

        foreach ($read->secondParameterTypes($map) as $records) {
            foreach ($records as $record) {
                if (! self::same($record, $model)) {
                    return self::ANOTHER;
                }

                $told = true;
            }
        }

        return $told ? self::TAKES : self::UNTOLD;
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
     * The policy files of the app that are in force for no model, as full
     * paths in path order. A file is in use where one of its classes is
     * among the classes handed in, is registered for a class or an interface
     * that exists, or is what the Gate gives for the model it is named for.
     *
     * Whose policy a file is gets told by names, so the list is a guess in
     * places. A file that cannot be read, or that holds no class but
     * abstract ones, is no policy anything can be said of, and is passed
     * over.
     *
     * The classes are read from the file's text. Two steps load a class,
     * and neither is about the file's own: namedFor() asks whether a model
     * is there, and the Gate makes the policy it has for that model. The
     * second is asked only for a file nothing before it settled, so mostly
     * for a model no resource shows. A policy that cannot be made is not in
     * force.
     *
     * @param  array<array-key, string>  $inForce  the classes the caller knows to be in force
     *
     * @return list<string>
     */
    public function unused(array $inForce): array
    {
        $used = [];

        foreach ($inForce as $policy) {
            $used[strtolower(ltrim($policy, '\\'))] = true;
        }

        foreach (Gate::policies() as $class => $policy) {
            if (is_string($policy) && self::existsAsAny((string) $class)) {
                $used[strtolower(ltrim($policy, '\\'))] = true;
            }
        }

        $files = array_merge(...array_values($this->listing()));
        sort($files, SORT_STRING);

        $unused = [];

        foreach ($files as $file) {
            $classes = self::concreteIn($file);

            if ($classes === []) {
                continue;
            }

            foreach ($classes as $class) {
                if (isset($used[strtolower($class)])) {
                    continue 2;
                }
            }

            foreach ($classes as $class) {
                if ($this->answersForItsModel($class)) {
                    continue 2;
                }
            }

            $unused[] = $file;
        }

        return $unused;
    }

    /**
     * The classes of a file that are not abstract, as written. A file that
     * cannot be read holds none.
     *
     * @return list<string>
     */
    private static function concreteIn(string $file): array
    {
        $read = self::readAsText($file);
        $concrete = [];

        foreach ($read?->classes() ?? [] as $class) {
            $map = $read->find($class);

            if (! is_array($map) || ! in_array('abstract', array_map(strtolower(...), $map['modifiers']), true)) {
                $concrete[] = $class;
            }
        }

        return $concrete;
    }

    /**
     * Whether the Gate gives this policy for the model it is named for. A
     * policy the Gate cannot make is not given.
     */
    private function answersForItsModel(string $policy): bool
    {
        $model = $this->namedFor($policy);

        if ($model === null) {
            return false;
        }

        try {
            $given = Gate::getPolicyFor($model);
        } catch (Throwable) {
            return false;
        }

        return is_object($given) && self::same($given::class, $policy);
    }

    /**
     * The classes of a file that are registered for nothing and named for
     * no model that exists, as written and in the file's order. A file that
     * cannot be read holds none.
     *
     * @return list<string>
     */
    private function unclaimedIn(string $file): array
    {
        $read = self::readAsText($file);

        if ($read === null) {
            return [];
        }

        $registered = [];

        foreach (Gate::policies() as $policy) {
            if (is_string($policy)) {
                $registered[strtolower(ltrim($policy, '\\'))] = true;
            }
        }

        $unclaimed = [];

        foreach ($read->classes() as $class) {
            if (! isset($registered[strtolower($class)]) && $this->namedFor($class) === null) {
                $unclaimed[] = $class;
            }
        }

        return $unclaimed;
    }

    /**
     * A file as the editor reads it, or null where it is no file, cannot be
     * read or does not parse. A link to a folder is not entered by the
     * walk, and so is listed under its name: it is no file.
     */
    private static function readAsText(string $file): ?PhpFile
    {
        $code = is_file($file) && is_readable($file) ? file_get_contents($file) : false;
        $read = is_string($code) ? PhpFile::read($code) : null;

        return $read instanceof PhpFile ? $read : null;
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
     * Whether a class or an interface is there: the Gate answers with a
     * policy registered for either.
     */
    private static function existsAsAny(string $class): bool
    {
        try {
            return self::exists($class) || interface_exists($class);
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

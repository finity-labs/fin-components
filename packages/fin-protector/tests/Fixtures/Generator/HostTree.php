<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Generator;

use Composer\Autoload\ClassLoader;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use FilesystemIterator;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * A host's project for one test, in the system's temporary folder: an app
 * folder with a Providers folder, a vendor folder, a provider list at
 * bootstrap/providers.php, a root namespace used once and mapped to the app
 * folder by a class loader of its own, and the host layout bound to it.
 *
 * The list is the tree's own, so no test reaches the one Testbench's
 * skeleton has. It is written as a new Laravel application writes it: a use
 * line and a short name, for an app provider of the tree that has no file.
 *
 * The loader is built with the tree's vendor folder, as Composer builds a
 * project's own, so the package locator calls a class under that folder a
 * package's and every other class of the tree the app's. The root namespace
 * is new for each tree because PHP cannot unload a class, and a loaded class
 * remembers the file it came from.
 *
 * GeneratorTestCase removes every tree when its test ends.
 */
final class HostTree
{
    /** @var array<string, self> the trees that are not removed yet, by folder */
    private static array $made = [];

    private static bool $watched = false;

    private ClassLoader $loader;

    private HostLayout $layout;

    /** Whether the tree has its provider list: the layout names the list's path only then. */
    private bool $hasProviders = true;

    /** @var list<string>|null the providers a cached config lists; null while the config is not cached */
    private ?array $cachedProviders = null;

    /** @var list<string> the providers the application has loaded */
    private array $loadedProviders = [];

    /** The root namespace, with its trailing backslash: a class of the app is $root.'Models\Post'. */
    public readonly string $root;

    /**
     * @param  string  $id  the twelve characters that are this tree's alone: the end of its folder's name and of its root namespace
     */
    private function __construct(
        private readonly string $folder,
        public readonly string $id,
    ) {
        $this->root = 'Host'.$id.'\\';
    }

    public static function make(): self
    {
        $id = bin2hex(random_bytes(6));
        $tree = new self(rtrim(sys_get_temp_dir(), '/').'/fin-protector-host-'.$id, $id);

        mkdir($tree->folder.'/app/Providers', 0777, true);
        mkdir($tree->folder.'/vendor', 0777, true);
        mkdir($tree->folder.'/bootstrap', 0777, true);

        file_put_contents($tree->folder.'/bootstrap/providers.php', "<?php\n\nuse {$tree->root}Providers\\AppServiceProvider;\n\nreturn [\n    AppServiceProvider::class,\n];\n");

        $tree->loader = new ClassLoader($tree->folder.'/vendor');
        $tree->loader->addPsr4($tree->root, $tree->folder.'/app');
        $tree->loader->register();

        $tree->bind();

        self::$made[$tree->folder] = $tree;

        if (! self::$watched) {
            // A run that dies of a fatal error reaches no tearDown, and would leave its trees behind.
            register_shutdown_function(self::removeAll(...));

            self::$watched = true;
        }

        return $tree;
    }

    /**
     * An Eloquent model of the app. $name is the class below the root
     * namespace, 'Models\Blog\Post'. Returns the class name.
     *
     * With $extends the model extends that class, a model of the tree, in
     * place of Eloquent's own. With $usePolicy it carries Laravel's
     * attribute that names its policy, written with the attribute's full
     * name, so the file loads on a Laravel that has no such class too.
     *
     * @return class-string
     */
    public function model(string $name, ?string $extends = null, ?string $usePolicy = null): string
    {
        return $this->write(
            $this->root.$name,
            $this->appFile($name),
            'extends \\'.ltrim($extends ?? Model::class, '\\'),
            "    protected \$guarded = [];\n",
            $usePolicy === null ? '' : '#[\\Illuminate\\Database\\Eloquent\\Attributes\\UsePolicy(\\'.ltrim($usePolicy, '\\')."::class)]\n",
        );
    }

    /**
     * An Eloquent model under its whole class name, in a file anywhere in
     * the tree: a module's model, a model in a second source folder, a model
     * whose file does not follow its namespace. $file is the path below the
     * tree's folder. The loader is not told: source() or classMap() does
     * that.
     *
     * @return class-string
     */
    public function modelAt(string $class, string $file): string
    {
        return $this->write(ltrim($class, '\\'), $this->path($file), 'extends \\'.Model::class, "    protected \$guarded = [];\n");
    }

    /**
     * One more source folder: the namespace prefix is mapped to a folder of
     * the tree, which is made if it is not there. With $first the folder is
     * asked before the ones the prefix has already, as Composer asks the
     * folders of one prefix in the order of its map. Returns the folder's
     * path.
     */
    public function source(string $prefix, string $folder, bool $first = false): string
    {
        $path = $this->path($folder);

        if (! is_dir($path)) {
            mkdir($path, 0777, true);
        }

        $this->loader->addPsr4(rtrim($prefix, '\\').'\\', $path, $first);

        return $path;
    }

    /**
     * A class the loader finds through its class map alone, in a file that
     * need not follow the class's namespace. $file is the path below the
     * tree's folder.
     */
    public function classMap(string $class, string $file): void
    {
        $this->loader->addClassMap([ltrim($class, '\\') => $this->path($file)]);
    }

    /**
     * A user class of the app, over the users table. With $extendsBase off
     * it is a model that implements the two contracts through Laravel's
     * traits and does not extend Laravel's base user class.
     *
     * @return class-string
     */
    public function userModel(string $name, bool $extendsBase = true): string
    {
        $heritage = $extendsBase
            ? 'extends \\Illuminate\\Foundation\\Auth\\User'
            : 'extends \\'.Model::class.' implements \\Illuminate\\Contracts\\Auth\\Authenticatable, \\Illuminate\\Contracts\\Auth\\Access\\Authorizable';

        $traits = $extendsBase
            ? ''
            : "    use \\Illuminate\\Auth\\Authenticatable;\n    use \\Illuminate\\Foundation\\Auth\\Access\\Authorizable;\n\n";

        return $this->write($this->root.$name, $this->appFile($name), $heritage, $traits."    protected \$table = 'users';\n\n    protected \$guarded = [];\n");
    }

    /**
     * An Eloquent model of a Composer package: the file goes under
     * vendor/<package>/src and the prefix is added to the tree's loader, so
     * the package locator names the package for it. The prefix is used as
     * it is given. A class that was loaded cannot be loaded again from
     * another file, so a test that loads the model gives a prefix no other
     * test uses, for example "Acme{$tree->id}\\Media\\".
     *
     * @param  string  $package  the full Composer name, 'acme/media'
     * @param  string  $prefix  the namespace the package maps to its src folder
     * @param  string  $name  the class below the prefix, 'Models\Media'
     *
     * @return class-string
     */
    public function packageModel(string $package, string $prefix, string $name): string
    {
        $prefix = rtrim($prefix, '\\').'\\';
        $source = $this->path('vendor/'.$package.'/src');

        if (! in_array($source, $this->loader->getPrefixesPsr4()[$prefix] ?? [], true)) {
            $this->loader->addPsr4($prefix, $source);
        }

        return $this->write($prefix.$name, $source.'/'.str_replace('\\', '/', $name).'.php', 'extends \\'.Model::class, "    protected \$guarded = [];\n");
    }

    /**
     * A Filament resource of the app for the model, put on the panel. Its
     * abilities are the config's default ones, changed through an entry
     * under fin-protector.overrides: $only keeps those abilities alone, $add
     * adds abilities (a list, or ability => label), $keys gives abilities
     * an exact key (ability => key). The registry is told to read again.
     * Asked a second time for one model, it puts the same class on the
     * other panel. With $as the resource is a second class for the model:
     * $as is its name below Filament\Resources, 'Archive\PostResource'.
     *
     * @param  class-string  $model
     * @param  list<string>  $only
     * @param  array<int|string, string>  $add
     * @param  array<string, string>  $keys
     *
     * @return class-string
     */
    public function resource(string $model, array $only = [], array $add = [], string $panel = 'desk', ?string $as = null, array $keys = []): string
    {
        // A package's model keeps its whole name, so two packages' models of one short name get two resources.
        $name = str_starts_with($model, $this->root)
            ? (string) preg_replace('/^Models\\\\/', '', substr($model, strlen($this->root)))
            : $model;

        $name = 'Filament\\Resources\\'.($as ?? $name.'Resource');

        $class = $this->write($this->root.$name, $this->appFile($name), 'extends \\'.Resource::class, "    protected static ?string \$model = \\{$model}::class;\n");

        Filament::getPanel($panel)->resources([$class]);

        $entry = array_filter(['only' => $only, 'add' => $add, 'keys' => $keys]);

        if ($entry !== []) {
            config()->set('fin-protector.overrides', [...(array) config('fin-protector.overrides', []), $class => $entry]);
        }

        app(PermissionRegistry::class)->forget();

        return $class;
    }

    /**
     * A file a developer wrote by hand: $code is written as it is given.
     * $name is the class below the root namespace, 'Policies\Blog\PostPolicy',
     * or the whole class name. Returns the file's path.
     */
    public function policy(string $name, string $code): string
    {
        return $this->put($this->appFile(str_starts_with($name, $this->root) ? substr($name, strlen($this->root)) : $name), $code);
    }

    /**
     * Any file of the tree, written as it is given: a policy outside the app
     * folder, a file under a folder the generator never reads. $relative is
     * the path below the tree's folder. Returns the file's path.
     */
    public function file(string $relative, string $code): string
    {
        return $this->put($this->path($relative), $code);
    }

    /**
     * The provider list, written as it is given, at bootstrap/providers.php.
     * Returns the file's path.
     */
    public function providers(string $code): string
    {
        $file = $this->put($this->path('bootstrap/providers.php'), $code);

        $this->hasProviders = true;
        $this->bind();

        return $file;
    }

    /**
     * An app on the older layout: the provider list is removed, and the
     * layout names no list.
     */
    public function withoutProviders(): void
    {
        if (is_file($this->path('bootstrap/providers.php'))) {
            unlink($this->path('bootstrap/providers.php'));
        }

        $this->hasProviders = false;
        $this->bind();
    }

    /**
     * A provider of the app, written as it is given, under app/Providers.
     * With no name it is the file of the provider the generator writes its
     * calls to. Returns the file's path.
     */
    public function provider(string $code, string $name = 'ProtectorPolicyServiceProvider'): string
    {
        return $this->put($this->path('app/Providers/'.$name.'.php'), $code);
    }

    /**
     * The class of the provider the generator writes its calls to, in the
     * tree's namespace.
     */
    public function providerClass(): string
    {
        return $this->root.'Providers\\ProtectorPolicyServiceProvider';
    }

    /**
     * The config is cached: the layout names the providers the cached
     * config lists, Laravel's own and the app's, and among them the
     * generator's provider or not.
     */
    public function cachedConfig(bool $listsProvider): void
    {
        $this->cachedProviders = [
            'Illuminate\\Auth\\AuthServiceProvider',
            $this->root.'Providers\\AppServiceProvider',
            ...($listsProvider ? [$this->providerClass()] : []),
        ];

        $this->bind();
    }

    /**
     * The application has the generator's provider loaded, by whatever
     * means: the layout names it among the loaded providers.
     */
    public function loadedProvider(): void
    {
        $this->loadedProviders = [$this->providerClass()];

        $this->bind();
    }

    /**
     * The tree's folder, or a path below it.
     */
    public function path(string $relative = ''): string
    {
        return $relative === '' ? $this->folder : $this->folder.'/'.ltrim($relative, '/');
    }

    /**
     * One checksum over the whole tree: every file with its path and its
     * content, every folder and every link by its path. Taken before and
     * after, it shows that nothing was written, moved or left behind.
     */
    public function hash(): string
    {
        $lines = [];

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->folder, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        /** @var SplFileInfo $item */
        foreach ($items as $item) {
            $path = substr($item->getPathname(), strlen($this->folder) + 1);

            $lines[] = match (true) {
                $item->isLink() => $path.' -> '.readlink($item->getPathname()),
                $item->isDir() => $path.'/',
                default => $path.' '.hash_file('sha256', $item->getPathname()),
            };
        }

        sort($lines);

        return hash('sha256', implode("\n", $lines));
    }

    /**
     * What a new PHP process would have: the tree's loader is taken off and
     * a new one registered with the same prefixes and the same class map.
     * Composer's loader remembers every class it did not find, so after a
     * file was written for such a class the old loader still says the class
     * is not there. A test of a second run calls this between the runs.
     */
    public function renewLoader(): void
    {
        $old = $this->loader;
        $old->unregister();

        $this->loader = new ClassLoader($this->folder.'/vendor');

        foreach ($old->getPrefixesPsr4() as $prefix => $folders) {
            $this->loader->setPsr4($prefix, $folders);
        }

        $this->loader->addClassMap($old->getClassMap());
        $this->loader->register();
    }

    /**
     * Takes the loader off, deletes the folder with all it holds, and takes
     * the tree's layout out of the container if it is still the bound one.
     */
    public function remove(): void
    {
        $this->loader->unregister();

        if (is_dir($this->folder) || is_link($this->folder)) {
            self::delete($this->folder);
        }

        unset(self::$made[$this->folder]);

        if (app()->resolved(HostLayout::class) && app(HostLayout::class) === $this->layout) {
            app()->forgetInstance(HostLayout::class);
        }
    }

    /**
     * Removes every tree that is still there.
     */
    public static function removeAll(): void
    {
        foreach (self::$made as $tree) {
            $tree->remove();
        }
    }

    /**
     * Binds the layout of the tree as it stands: with the list's path while
     * the tree has a list, and with what the tree was told of the cached
     * config and of the loaded providers. A layout is not changed once it
     * is made, so each change binds a new one.
     */
    private function bind(): void
    {
        $this->layout = new HostLayout(
            basePath: $this->folder,
            appPath: $this->folder.'/app',
            appNamespace: $this->root,
            vendorPaths: [$this->folder.'/vendor'],
            providersPath: $this->hasProviders ? $this->folder.'/bootstrap/providers.php' : null,
            cachedProviders: $this->cachedProviders,
            loadedProviders: $this->loadedProviders,
        );

        app()->instance(HostLayout::class, $this->layout);
    }

    private function appFile(string $name): string
    {
        return $this->folder.'/app/'.str_replace('\\', '/', $name).'.php';
    }

    /**
     * Writes one class into its file and gives the class name back. $lead
     * stands before the class line: an attribute with its line end.
     *
     * @return class-string
     */
    private function write(string $class, string $file, string $heritage, string $body, string $lead = ''): string
    {
        if (class_exists($class, false) && (new ReflectionClass($class))->getFileName() !== $file) {
            throw new LogicException("{$class} is loaded already, from another file. PHP cannot load a class twice: give it a name no other test uses.");
        }

        $cut = (int) strrpos($class, '\\');

        $this->put($file, "<?php\n\nnamespace ".substr($class, 0, $cut).";\n\n{$lead}class ".substr($class, $cut + 1)." {$heritage}\n{\n{$body}}\n");

        /** @var class-string $class */
        return $class;
    }

    private function put(string $file, string $code): string
    {
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }

        file_put_contents($file, $code);

        return $file;
    }

    /**
     * A folder a test made read-only is made writable first, and a link is
     * removed without being followed.
     */
    private static function delete(string $path): void
    {
        if (is_link($path) || ! is_dir($path)) {
            unlink($path);

            return;
        }

        chmod($path, 0700);

        foreach (array_diff((array) scandir($path), ['.', '..']) as $item) {
            self::delete($path.'/'.$item);
        }

        rmdir($path);
    }
}

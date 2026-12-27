<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use Composer\Autoload\ClassLoader;
use Illuminate\Foundation\Application;
use Throwable;

/**
 * Where the host's files are: the project root, the app folder, the app's
 * root namespace and the folders Composer installs packages into. And what
 * the application says of its providers: where its provider list is, which
 * providers a cached config lists, and which providers it has loaded.
 *
 * The generator asks this class and never the application's path helpers
 * itself, so a test can bind a layout that points at a folder of its own.
 * Under Testbench the application's own folders lie inside the package's
 * vendor folder, where no test may leave a file.
 */
final class HostLayout
{
    /**
     * The short name of the provider the generator writes its calls to.
     */
    private const PROVIDER = 'ProtectorPolicyServiceProvider';

    /**
     * @param  string|null  $appNamespace  with its trailing backslash, or null where Composer maps nothing to the app folder
     * @param  list<string>  $vendorPaths
     * @param  string|null  $providersPath  the app's provider list, bootstrap/providers.php, or null where the app has none
     * @param  list<string>|null  $cachedProviders  the providers a cached config lists, as they stand there; null where the config is not cached
     * @param  list<string>  $loadedProviders  the providers the application has loaded
     */
    public function __construct(
        public readonly string $basePath,
        public readonly string $appPath,
        public readonly ?string $appNamespace,
        public readonly array $vendorPaths,
        public readonly ?string $providersPath = null,
        public readonly ?array $cachedProviders = null,
        public readonly array $loadedProviders = [],
    ) {}

    /**
     * The layout of the running application. The vendor folders are the ones
     * Composer's registered class loaders name and the project's own, each
     * once and as written.
     *
     * This is the one place that asks the application for its provider
     * list, its cached config and its loaded providers. Nothing is thrown
     * on an application that was never booted: what cannot be asked there
     * is taken as not there.
     */
    public static function fromApplication(Application $app): self
    {
        try {
            $namespace = $app->getNamespace();
        } catch (Throwable) {
            // Laravel found no namespace mapped to the app folder, or could not read composer.json at all.
            $namespace = null;
        }

        $vendorPaths = [];

        foreach ([...array_keys(ClassLoader::getRegisteredLoaders()), $app->basePath('vendor')] as $folder) {
            $vendorPaths[self::clean((string) $folder)] ??= (string) $folder;
        }

        return new self(
            $app->basePath(),
            $app->path(),
            $namespace,
            array_values($vendorPaths),
            self::providersPathOf($app),
            self::cachedProvidersOf($app),
            self::loadedProvidersOf($app),
        );
    }

    /**
     * The class of the provider the generator writes its calls to, in the
     * app's namespace. Null where the app's namespace is not known.
     */
    public function providerClass(): ?string
    {
        return $this->appNamespace === null ? null : rtrim($this->appNamespace, '\\').'\\Providers\\'.self::PROVIDER;
    }

    /**
     * That class's file under the app folder. Null where the app's
     * namespace is not known.
     */
    public function providerFile(): ?string
    {
        return $this->appNamespace === null ? null : rtrim($this->appPath, '/\\').'/Providers/'.self::PROVIDER.'.php';
    }

    /**
     * Whether the application has a provider loaded, by whatever means: its
     * list, its config, or another provider that registers it. Compared
     * without regard to case and to a leading backslash.
     */
    public function loads(string $provider): bool
    {
        return self::holds($this->loadedProviders, $provider);
    }

    /**
     * Whether a cached config keeps a provider from being registered. Under
     * a cached config Laravel registers the providers the cache lists and
     * never reads the provider list, so a provider the cache does not list
     * is not registered until the config is cached again. A provider the
     * application has loaded all the same is in force whatever the cached
     * list says. Compared as loads() compares.
     */
    public function configHides(string $provider): bool
    {
        return $this->cachedProviders !== null
            && ! self::holds($this->cachedProviders, $provider)
            && ! $this->loads($provider);
    }

    /**
     * The path from the project root, with no leading slash, as a line of
     * output names a file. A path that is not inside the project is given
     * back as it is.
     */
    public function relative(string $path): string
    {
        return self::below(self::clean($path), self::clean($this->basePath))
            ?? self::below($this->real($path), $this->real($this->basePath))
            ?? $path;
    }

    /**
     * Whether a path is a vendor folder or lies under one, by the path as it
     * is written or by where it really is. A file that is not there yet is
     * judged by the nearest folder above it that is.
     */
    public function inVendor(string $path): bool
    {
        $written = self::clean($path);
        $real = $this->real($path);

        foreach ($this->vendorPaths as $vendor) {
            if ($vendor === '') {
                continue;
            }

            if (self::within($written, self::clean($vendor)) || self::within($real, $this->real($vendor))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a path really is the project root or lies under it. A link
     * inside the project that leads out of it is outside.
     */
    public function inProject(string $path): bool
    {
        return self::within($this->real($path), $this->real($this->basePath));
    }

    /**
     * Where a path really is: every link resolved as far as the path exists,
     * what does not exist yet added to that, and the dots folded. A link
     * cannot hide where a file would be written.
     */
    public function real(string $path): string
    {
        $rest = '';
        $current = $path;

        while (($resolved = realpath($current)) === false) {
            $parent = dirname($current);

            if ($parent === $current) {
                $resolved = $current;

                break;
            }

            $rest = '/'.basename($current).$rest;
            $current = $parent;
        }

        return self::clean($resolved.$rest);
    }

    /**
     * The path of the application's provider list, or null where no file is
     * there: an app on the older layout has none.
     */
    private static function providersPathOf(Application $app): ?string
    {
        try {
            $path = $app->getBootstrapProvidersPath();
        } catch (Throwable) {
            return null;
        }

        return is_file($path) ? $path : null;
    }

    /**
     * The providers a cached config lists, or null where the config is not
     * cached. The config is read only where it is cached. A cached config
     * that cannot be read lists none.
     *
     * @return list<string>|null
     */
    private static function cachedProvidersOf(Application $app): ?array
    {
        try {
            if (! $app->configurationIsCached()) {
                return null;
            }
        } catch (Throwable) {
            return null;
        }

        try {
            $listed = $app->make('config')->get('app.providers');
        } catch (Throwable) {
            return [];
        }

        return array_values(array_filter(is_array($listed) ? $listed : [], 'is_string'));
    }

    /**
     * @return list<string> the providers the application has loaded, by class
     */
    private static function loadedProvidersOf(Application $app): array
    {
        try {
            return array_map('strval', array_keys($app->getLoadedProviders()));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Whether a list of class names holds a class, without regard to case
     * and to a leading backslash.
     *
     * @param  array<array-key, mixed>  $classes
     */
    private static function holds(array $classes, string $class): bool
    {
        $wanted = strtolower(ltrim($class, '\\'));

        foreach ($classes as $listed) {
            if (is_string($listed) && strtolower(ltrim($listed, '\\')) === $wanted) {
                return true;
            }
        }

        return false;
    }

    /**
     * A path with one kind of separator, no doubled or trailing one, and its
     * dots folded on the text alone.
     */
    private static function clean(string $path): string
    {
        if (DIRECTORY_SEPARATOR !== '/') {
            $path = str_replace(DIRECTORY_SEPARATOR, '/', $path);
        }

        $absolute = str_starts_with($path, '/');
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment !== '..') {
                $segments[] = $segment;
            } elseif ($segments !== [] && end($segments) !== '..') {
                array_pop($segments);
            } elseif (! $absolute) {
                $segments[] = $segment;
            }
        }

        return ($absolute ? '/' : '').implode('/', $segments);
    }

    /**
     * Whether a cleaned path is the cleaned folder or lies under it.
     */
    private static function within(string $path, string $folder): bool
    {
        return $path === $folder || self::below($path, $folder) !== null;
    }

    /**
     * What follows the cleaned folder in a cleaned path under it, or null for
     * a path that is not under it. A folder that only begins with the same
     * letters is not under it.
     */
    private static function below(string $path, string $folder): ?string
    {
        $prefix = rtrim($folder, '/').'/';

        return $folder !== '' && strlen($path) > strlen($prefix) && str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : null;
    }
}

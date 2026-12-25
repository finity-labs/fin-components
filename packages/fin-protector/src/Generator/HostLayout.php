<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use Composer\Autoload\ClassLoader;
use Illuminate\Foundation\Application;
use Throwable;

/**
 * Where the host's files are: the project root, the app folder, the app's
 * root namespace and the folders Composer installs packages into.
 *
 * The generator asks this class and never the application's path helpers
 * itself, so a test can bind a layout that points at a folder of its own.
 * Under Testbench the application's own folders lie inside the package's
 * vendor folder, where no test may leave a file.
 */
final class HostLayout
{
    /**
     * @param  string|null  $appNamespace  with its trailing backslash, or null where Composer maps nothing to the app folder
     * @param  list<string>  $vendorPaths
     */
    public function __construct(
        public readonly string $basePath,
        public readonly string $appPath,
        public readonly ?string $appNamespace,
        public readonly array $vendorPaths,
    ) {}

    /**
     * The layout of the running application. The vendor folders are the ones
     * Composer's registered class loaders name and the project's own, each
     * once and as written.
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

        return new self($app->basePath(), $app->path(), $namespace, array_values($vendorPaths));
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

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use Composer\Autoload\ClassLoader;

/**
 * Tells which Composer package a class lives in, from Composer's own
 * autoload map. The map names a package's folder by the path it was
 * installed under, so a package installed through a symlink is still found
 * under its own name. A class of the root package is the app's own.
 */
final class PackageLocator
{
    /** @var array<string, array{package: ?string, root: ?string}> */
    private array $located = [];

    /**
     * The Composer name of the class's package, without the vendor part,
     * or null for a class of the app.
     */
    public function packageOf(string $class): ?string
    {
        $package = $this->locate($class)['package'];

        return $package === null ? null : substr($package, strpos($package, '/') + 1);
    }

    /**
     * package: the full Composer name, or null for a class of the app.
     * root: the namespace prefix the class was found under, with its
     * trailing backslash, or null when the map does not say.
     *
     * @return array{package: ?string, root: ?string}
     */
    public function locate(string $class): array
    {
        return $this->located[$class] ??= $this->search(ltrim($class, '\\'));
    }

    /**
     * @return array{package: ?string, root: ?string}
     */
    private function search(string $class): array
    {
        $found = null;

        foreach (ClassLoader::getRegisteredLoaders() as $vendorDirectory => $loader) {
            foreach ($loader->getPrefixesPsr4() as $prefix => $directories) {
                // The longest prefix that holds the file wins, as it does for Composer itself.
                if (! str_starts_with($class, $prefix) || ($found !== null && strlen($prefix) <= strlen($found[0]))) {
                    continue;
                }

                $file = str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

                foreach ($directories as $directory) {
                    // Several packages can share one prefix, so the folder that holds the file is the one that counts.
                    if (is_file($directory.'/'.$file)) {
                        $found = [$prefix, $directory, (string) $vendorDirectory];

                        break;
                    }
                }
            }
        }

        if ($found !== null) {
            return ['package' => $this->packageIn($found[1], $found[2]), 'root' => $found[0]];
        }

        // Not under any PSR-4 prefix: a class map or PSR-0. The loader still knows the file.
        foreach (ClassLoader::getRegisteredLoaders() as $vendorDirectory => $loader) {
            $file = $loader->findFile($class);

            if (is_string($file)) {
                return ['package' => $this->packageIn($file, (string) $vendorDirectory), 'root' => null];
            }
        }

        return ['package' => null, 'root' => null];
    }

    /**
     * A path below the vendor directory starts with the package's name. The
     * paths are compared as Composer wrote them, with no symlink resolved.
     */
    private function packageIn(string $path, string $vendorDirectory): ?string
    {
        $path = $this->normalise($path);
        $vendorDirectory = $this->normalise($vendorDirectory).'/';

        if (! str_starts_with($path, $vendorDirectory)) {
            return null;
        }

        $segments = explode('/', substr($path, strlen($vendorDirectory)));

        return count($segments) >= 2 && $segments[0] !== '' && $segments[1] !== '' ? $segments[0].'/'.$segments[1] : null;
    }

    /**
     * Folds "vendor/composer/../acme/audit" into "vendor/acme/audit" on the
     * text alone.
     */
    private function normalise(string $path): string
    {
        $segments = [];

        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '.') {
                continue;
            }

            if ($segment === '..' && $segments !== [] && ! in_array(end($segments), ['', '..'], true)) {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return rtrim(implode('/', $segments), '/');
    }
}

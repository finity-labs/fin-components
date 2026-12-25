<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Registry\PackageLocator;
use Illuminate\Support\Str;
use ReflectionClass;
use Throwable;

/**
 * Says where a model's policy goes: the class and the file.
 *
 * A model of a Composer package gets its policy in the app, under
 * Policies\Vendor and the package's short name in studly case. A model of
 * the app whose namespace has exactly one Models segment has that segment
 * turned into Policies. Any other model of the app gets its policy beside
 * it, in a Policies folder.
 *
 * The path of an app model's policy is worked out from the model's own
 * file, so the policy lands in the source folder the model is in, also
 * where Composer maps the namespace to more than one folder.
 *
 * It never lists the places Laravel looks in, loads no policy, writes
 * nothing and throws nothing: where no target can be worked out, the target
 * carries the reason.
 */
final class PolicyTargets
{
    public function __construct(
        private readonly HostLayout $layout,
        private readonly PackageLocator $packages,
    ) {}

    /**
     * @param  string  $model  the model's class
     */
    public function for(string $model): PolicyTarget
    {
        $model = ltrim($model, '\\');
        $cut = strrpos($model, '\\');
        $namespace = $cut === false ? [] : explode('\\', substr($model, 0, $cut));
        $short = $cut === false ? $model : substr($model, $cut + 1);

        $package = $this->packages->packageOf($model);

        if ($package !== null) {
            return $this->inTheApp($short, $package, $this->packages->locate($model)['package']);
        }

        return $this->byTheModel($model, $namespace, $short);
    }

    /**
     * A package's model. The folder under Policies\Vendor is named by the
     * package's name after the slash; the target itself names the package
     * in full.
     */
    private function inTheApp(string $short, string $name, ?string $package): PolicyTarget
    {
        if ($this->layout->appNamespace === null) {
            return new PolicyTarget(null, null, $package, 'the app\'s root namespace could not be read');
        }

        $folder = Str::studly($name);

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $folder) !== 1) {
            return new PolicyTarget(null, null, $package, 'the package\'s name cannot be part of a class name');
        }

        return new PolicyTarget(
            rtrim($this->layout->appNamespace, '\\').'\\Policies\\Vendor\\'.$folder.'\\'.$short.'Policy',
            rtrim($this->layout->appPath, '/\\').'/Policies/Vendor/'.$folder.'/'.$short.'Policy.php',
            $package,
        );
    }

    /**
     * A model of the app. The namespace's segments and the folders above
     * the model's file are walked up together from the right, as far as
     * the folder that stands for Models.
     *
     * @param  list<string>  $namespace
     */
    private function byTheModel(string $model, array $namespace, string $short): PolicyTarget
    {
        $unplaced = new PolicyTarget(null, null, null, 'the model\'s file does not follow its namespace');

        try {
            $file = class_exists($model) ? (new ReflectionClass($model))->getFileName() : false;
        } catch (Throwable) {
            // The model's file fails while it loads.
            return $unplaced;
        }

        if (! is_string($file)) {
            return $unplaced;
        }

        $folders = explode('/', DIRECTORY_SEPARATOR === '/' ? $file : str_replace(DIRECTORY_SEPARATOR, '/', $file));

        if (array_pop($folders) !== $short.'.php') {
            return $unplaced;
        }

        $models = array_keys($namespace, 'Models', true);

        if (count($models) !== 1) {
            return new PolicyTarget(
                implode('\\', [...$namespace, 'Policies', $short.'Policy']),
                implode('/', [...$folders, 'Policies', $short.'Policy.php']),
                null,
            );
        }

        $below = array_slice($namespace, $models[0] + 1);
        $depth = count($below) + 1;

        if (array_slice($folders, -$depth) !== ['Models', ...$below]) {
            return $unplaced;
        }

        $namespace[$models[0]] = 'Policies';

        return new PolicyTarget(
            implode('\\', [...$namespace, $short.'Policy']),
            implode('/', [...array_slice($folders, 0, -$depth), 'Policies', ...$below, $short.'Policy.php']),
            null,
        );
    }
}

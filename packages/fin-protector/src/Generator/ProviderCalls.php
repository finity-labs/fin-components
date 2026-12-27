<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Files\PhpFile;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Reads the Gate::policy() calls of the one provider the generator writes.
 * The file is read as text, and the provider is not loaded for it. No other
 * provider of the host is looked at.
 *
 * What the Gate holds for a call's model is looked up in the Gate's own
 * map. The Gate is never asked for the model's policy: it would make it,
 * and throw where the class is gone.
 */
final class ProviderCalls
{
    public function __construct(private readonly HostLayout $layout) {}

    /**
     * Every call that names two classes, in the order written. A call with
     * another argument is passed over: nothing can be said of it. Where
     * there is no provider, or its file cannot be read, does not parse or
     * does not hold the class, the list is empty.
     *
     * Whether a policy class is there is asked of PHP, which loads it.
     *
     * @return list<ProviderCall>
     */
    public function read(): array
    {
        $file = $this->layout->providerFile();
        $class = $this->layout->providerClass();

        if ($file === null || $class === null || ! is_file($file) || ! is_readable($file)) {
            return [];
        }

        $code = file_get_contents($file);
        $read = is_string($code) ? PhpFile::read($code) : null;
        $map = $read instanceof PhpFile ? $read->find($class) : null;

        if (! $read instanceof PhpFile || ! is_array($map)) {
            return [];
        }

        $calls = [];

        foreach ($read->staticCalls($map, [Gate::class, 'Gate'], 'policy') as $call) {
            if (! $call['read'] || count($call['classes']) !== 2) {
                continue;
            }

            $model = ltrim($call['classes'][0], '\\');
            $policy = ltrim($call['classes'][1], '\\');

            $calls[] = new ProviderCall($model, $policy, self::exists($policy), self::held($model), $file);
        }

        return $calls;
    }

    /**
     * The class the Gate's own map holds under this very name, with or
     * without a leading backslash. The Gate looks a model up as an exact
     * string, so a name in another case is another name.
     */
    private static function held(string $model): ?string
    {
        $policies = Gate::policies();
        $held = $policies[$model] ?? $policies['\\'.$model] ?? null;

        return match (true) {
            is_string($held) => ltrim($held, '\\'),
            is_object($held) => $held::class,
            default => null,
        };
    }

    /**
     * Whether a class is there. A class whose file fails while it loads
     * counts as there: it is written, and it is not gone.
     */
    private static function exists(string $class): bool
    {
        try {
            return class_exists($class);
        } catch (Throwable) {
            return true;
        }
    }
}

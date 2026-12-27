<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

/**
 * The text of the provider the generator writes its calls to: a plain
 * Laravel provider whose boot() registers one policy per call, and nothing
 * of the package. It has no docblock and no strict_types line, as a
 * provider of a new Laravel app has none.
 *
 * Both names of a call are written in full with a leading backslash. The
 * model is written as the line holds it, which is as its class is declared.
 */
final class ProviderText
{
    private const FACADE = 'Illuminate\\Support\\Facades\\Gate';

    private const PARENT = 'Illuminate\\Support\\ServiceProvider';

    /**
     * A new provider with one call per line given, in the order given.
     *
     * @param  string  $class  the provider's class
     * @param  list<Registration>  $registrations
     */
    public function newFile(string $class, array $registrations): string
    {
        $class = ltrim($class, '\\');
        $cut = strrpos($class, '\\');
        $namespace = $cut === false ? '' : substr($class, 0, $cut);
        $short = $cut === false ? $class : substr($class, $cut + 1);
        $body = '';

        foreach ($registrations as $line) {
            foreach (explode("\n", $this->call($line)) as $text) {
                $body .= '        '.$text."\n";
            }
        }

        return "<?php\n\n"
            .($namespace === '' ? '' : "namespace {$namespace};\n\n")
            .'use '.self::FACADE.";\n"
            .'use '.self::PARENT.";\n\n"
            ."class {$short} extends ServiceProvider\n{\n"
            ."    public function boot(): void\n    {\n"
            .$body
            ."    }\n}\n";
    }

    /**
     * One call as a statement, written from column 0 with four blanks a
     * level and no line end after it: the model and the policy each on a
     * line of their own.
     *
     * @param  string  $gate  the name the file has for the Gate facade
     */
    public function call(Registration $line, string $gate = 'Gate'): string
    {
        return $gate."::policy(\n"
            .'    \\'.ltrim($line->model, '\\')."::class,\n"
            .'    \\'.ltrim($line->policy, '\\')."::class,\n"
            .');';
    }
}

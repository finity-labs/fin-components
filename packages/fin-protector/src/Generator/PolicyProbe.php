<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use Composer\Autoload\ClassLoader;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Throwable;

/**
 * Asks a fresh PHP process what Laravel has in force for each resource
 * model. The process that wrote a policy cannot say: Composer's loader
 * remembers every class it did not find, so the Gate there still answers
 * as it did before the write.
 *
 * The fresh process runs the hidden command fin-protector:policy-state with
 * the host's own artisan, in the project folder, and prints one JSON object
 * per line. Only those lines are read, and the exit code is trusted for
 * nothing: a process can end with 0 and an unfinished list.
 *
 * A policy that does not load ends that process. Its last line then names
 * the model it was asking, so that model is noted with what PHP said, and
 * the process is started once more without it. Whatever else goes wrong
 * ends as "not checked" with the reason, and nothing is thrown.
 */
final class PolicyProbe
{
    private const COMMAND = 'fin-protector:policy-state';

    private const SECONDS = 60;

    private const NOT_RUN = 'the process could not be run: %s';

    private const TOO_LONG = 'the process took longer than %d seconds';

    private const NO_CLOSING_LINE = 'the process ended with exit code %s and without its closing line';

    private const AGAIN = 'the process ended at %s again';

    private const NO_WORD = 'the process ended with exit code %s';

    public function __construct(private readonly HostLayout $layout) {}

    /**
     * @return array{checked: bool, reason: string|null, states: array<string, array{policy: string|null, file: string|null, callable: list<string>}>, dead: array<string, string>} states is what Laravel has in force by model; dead is what PHP said by model, for each model whose policy ended the process; reason says why nothing could be checked
     */
    public function ask(): array
    {
        $states = [];
        $dead = [];

        while (true) {
            try {
                $result = Process::path($this->layout->basePath)
                    ->timeout(self::SECONDS)
                    ->run([
                        \Illuminate\Support\php_binary(),
                        \Illuminate\Support\artisan_binary(),
                        self::COMMAND,
                        '--no-ansi',
                        ...array_map(static fn (string $model): string => '--except='.$model, array_keys($dead)),
                    ]);

                $output = (string) $result->output();
                $errors = (string) $result->errorOutput();
                $exit = (string) ($result->exitCode() ?? 'unknown');
            } catch (ProcessTimedOutException|SymfonyTimeout) {
                return self::notChecked(sprintf(self::TOO_LONG, self::SECONDS), $states, $dead);
            } catch (Throwable $thrown) {
                return self::notChecked(sprintf(self::NOT_RUN, rtrim($thrown->getMessage(), '.')), $states, $dead);
            }

            $read = self::read($output);
            $states = [...$states, ...$read['states']];

            if ($read['done']) {
                return ['checked' => true, 'reason' => null, 'states' => $states, 'dead' => $dead];
            }

            $said = self::firstWords($output) ?? self::firstWords($errors);
            $open = $read['open'];

            if ($open === null) {
                return self::notChecked(sprintf(self::NO_CLOSING_LINE, $exit).($said === null ? '' : ': '.$said), $states, $dead);
            }

            // The process was told to leave this model out and ended on it again: asking a third time would end the same way.
            if (isset($dead[$open])) {
                return self::notChecked(sprintf(self::AGAIN, $open), $states, $dead);
            }

            $dead[$open] = $read['died'] ?? $said ?? sprintf(self::NO_WORD, $exit);
        }
    }

    /**
     * Whether a registered Composer loader answers from its class map
     * alone. Such a loader does not find a new class until the map is
     * built again.
     */
    public function classmapIsAuthoritative(): bool
    {
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            if ($loader->isClassMapAuthoritative()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether PHP will not find a class until Composer's class map is built
     * again: a registered loader answers from its class map alone, and no
     * registered loader's class map holds the class, by its exact name as
     * Composer looks it up.
     *
     * The maps are read and no loader is asked for the class: a loader
     * remembers every class it did not find.
     */
    public function classmapLacks(string $class): bool
    {
        $class = ltrim($class, '\\');
        $authoritative = false;

        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            if (isset($loader->getClassMap()[$class])) {
                return false;
            }

            $authoritative = $authoritative || $loader->isClassMapAuthoritative();
        }

        return $authoritative;
    }

    /**
     * The command's lines, read: what it answered by model, whether it
     * reached its closing line, the model it was asking when it ended, and
     * what it said PHP's last word was.
     *
     * @return array{states: array<string, array{policy: string|null, file: string|null, callable: list<string>}>, done: bool, open: string|null, died: string|null}
     */
    private static function read(string $output): array
    {
        $states = [];
        $done = false;
        $open = null;
        $died = null;

        foreach (self::lines($output) as $line) {
            $said = self::decoded($line);

            if ($said === null) {
                continue;
            }

            if (($said['done'] ?? null) === true) {
                $done = true;
            } elseif (is_string($said['asking'] ?? null)) {
                $open = $said['asking'];
                $died = null;
            } elseif (is_string($said['died'] ?? null)) {
                $open = $said['died'];
                $died = is_string($said['message'] ?? null) && trim($said['message']) !== '' ? trim($said['message']) : null;
            } elseif (is_string($said['model'] ?? null)) {
                $states[$said['model']] = [
                    'policy' => is_string($said['policy'] ?? null) ? $said['policy'] : null,
                    'file' => is_string($said['file'] ?? null) ? $said['file'] : null,
                    'callable' => array_values(array_filter(is_array($said['callable'] ?? null) ? $said['callable'] : [], 'is_string')),
                ];

                if ($open === $said['model']) {
                    $open = null;
                    $died = null;
                }
            }
        }

        return ['states' => $states, 'done' => $done, 'open' => $open, 'died' => $died];
    }

    /**
     * The first line of a text that is not empty and is none of the
     * command's own lines: where a process ended early, what PHP or
     * Laravel printed.
     */
    private static function firstWords(string $text): ?string
    {
        foreach (self::lines($text) as $line) {
            if ($line !== '' && self::decoded($line) === null) {
                return $line;
            }
        }

        return null;
    }

    /**
     * A line of the command's own: one that begins with a brace and is a
     * JSON object. Anything else is null.
     *
     * @return array<array-key, mixed>|null
     */
    private static function decoded(string $line): ?array
    {
        if (! str_starts_with($line, '{')) {
            return null;
        }

        $decoded = json_decode($line, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return list<string> the lines of a text, each without the blanks around it
     */
    private static function lines(string $text): array
    {
        return array_map('trim', preg_split('/\R/', $text) ?: []);
    }

    /**
     * @param  array<string, array{policy: string|null, file: string|null, callable: list<string>}>  $states
     * @param  array<string, string>  $dead
     *
     * @return array{checked: false, reason: string, states: array<string, array{policy: string|null, file: string|null, callable: list<string>}>, dead: array<string, string>}
     */
    private static function notChecked(string $reason, array $states, array $dead): array
    {
        return ['checked' => false, 'reason' => $reason, 'states' => $states, 'dead' => $dead];
    }
}

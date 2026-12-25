<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Commands;

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use ReflectionClass;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Says what Laravel has in force for each resource model, one JSON object
 * per line. The generator starts it in a fresh PHP process after it wrote,
 * because the process that wrote cannot see its own new files. Nobody types
 * it, so it is hidden. It reads only, and runs in production like anywhere.
 *
 * Before each model a line says which model is asked. A policy that does
 * not load ends the process there and then, and the reader knows from that
 * line which model it was. For the same reason the models are listed from
 * discovery alone and never through the registry: the registry reads every
 * model's policy while it is built, so one that does not load would end the
 * process before the first line, and a model the reader asked to leave out
 * would be loaded all the same.
 *
 * The lines: {"asking": model}, then {"model", "policy", "file",
 * "callable"}; {"died": model, "message"} before the process ends on a
 * model; {"done": true} at the end.
 */
class PolicyStateCommand extends Command
{
    protected $signature = 'fin-protector:policy-state {--except=* : Models to leave out}';

    protected $description = 'Print the policy Laravel has in force for each resource model, as JSON lines';

    protected $hidden = true;

    /**
     * The model that is being asked, for the last line of a process that a
     * fatal error ends. Null while none is.
     */
    private static ?string $asking = null;

    private static bool $watching = false;

    public function handle(PolicyText $text): int
    {
        $except = array_map(self::named(...), array_filter((array) $this->option('except'), 'is_string'));

        self::watch();

        foreach ($this->models($text) as $model => $methods) {
            if (in_array(self::named($model), $except, true)) {
                continue;
            }

            $this->say(['asking' => $model]);

            self::$asking = $model;

            try {
                $policy = Gate::getPolicyFor($model);
            } catch (Throwable $thrown) {
                // The process ends here on purpose: the reader notes the model and asks again without it.
                $this->say(['died' => $model, 'message' => $thrown->getMessage()]);

                throw $thrown;
            } finally {
                self::$asking = null;
            }

            if (! is_object($policy)) {
                $this->say(['model' => $model, 'policy' => null, 'file' => null, 'callable' => []]);

                continue;
            }

            $file = (new ReflectionClass($policy))->getFileName();

            $this->say([
                'model' => $model,
                'policy' => $policy::class,
                'file' => is_string($file) ? $file : null,
                // Laravel's own test for a method it would call.
                'callable' => array_values(array_filter($methods, static fn (string $method): bool => is_callable([$policy, $method]))),
            ]);
        }

        $this->say(['done' => true]);

        return self::SUCCESS;
    }

    /**
     * Every resource model on a registered panel, in discovery's order,
     * with the method Laravel calls for each of its abilities: the models
     * the planner plans, listed without one question to Laravel about a
     * policy. The discovery class is chosen as the registry chooses it.
     *
     * @return array<class-string, list<string>>
     */
    private function models(PolicyText $text): array
    {
        $panels = Filament::getPanels();
        $found = $this->discovered();
        $result = $found->with(entities: array_values(array_filter($found->entities, static fn (Entity $entity): bool => isset($panels[$entity->panel]))));
        $models = [];

        foreach ($result->entities as $entity) {
            if ($entity->type !== EntityType::Resource || $entity->model === null || isset($models[$entity->model])) {
                continue;
            }

            $models[$entity->model] = array_values(array_unique(array_filter(array_map($text->methodName(...), $result->abilitiesOfModel($entity->model)))));
        }

        return $models;
    }

    /**
     * What discovery finds, as the registry gets it: from the class the
     * config names where that fits the contract and can be made, else from
     * the package's own; and where a host's class throws, from the
     * package's own again. The registry records each of these as a
     * finding. Here nothing is recorded: the answer is for a program.
     */
    private function discovered(): DiscoveryResult
    {
        $class = config('fin-protector.resolvers.discovery');

        try {
            $discovery = is_string($class) && class_exists($class) && is_a($class, DiscoversPermissions::class, true) ? $this->laravel->make($class) : null;
        } catch (Throwable) {
            $discovery = null;
        }

        if (! $discovery instanceof DiscoversPermissions) {
            $discovery = $this->laravel->make(PanelDiscovery::class);
        }

        try {
            return $discovery->discover();
        } catch (Throwable) {
            return $discovery instanceof PanelDiscovery ? new DiscoveryResult([], [], []) : $this->laravel->make(PanelDiscovery::class)->discover();
        }
    }

    /**
     * One line, written the moment it is there, as it is given: no tag in
     * a class name is read as formatting.
     *
     * @param  array<string, mixed>  $line
     */
    private function say(array $line): void
    {
        $this->output->writeln(self::json($line), OutputInterface::OUTPUT_RAW);
    }

    /**
     * Watches for a fatal error, once per process. A policy file that does
     * not load ends the process with one, and no code can catch it. The
     * line written here on the way out carries PHP's own message, whatever
     * the application prints for the error.
     */
    private static function watch(): void
    {
        if (self::$watching) {
            return;
        }

        self::$watching = true;

        register_shutdown_function(static function (): void {
            $error = error_get_last();

            if (self::$asking === null || $error === null || ! in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true)) {
                return;
            }

            echo "\n".self::json(['died' => self::$asking, 'message' => $error['message']])."\n";
        });
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private static function json(array $line): string
    {
        return (string) json_encode($line, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * A class name as it is compared: in lower case, with no leading
     * backslash.
     */
    private static function named(string $class): string
    {
        return strtolower(ltrim($class, '\\'));
    }
}

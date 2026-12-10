<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;
use Illuminate\Support\Str;

/**
 * Builds a key from the config's template and case setting. A resource's
 * key follows its model, a page's or widget's its own class.
 */
final class KeyBuilder implements BuildsPermissionKeys
{
    public const DEFAULT_FORMAT = '{folders}.{model}.{ability}';

    public const DEFAULT_CASE = 'kebab';

    public const CASES = ['kebab', 'snake', 'camel', 'pascal'];

    private const PLACEHOLDERS = ['folders', 'model', 'ability'];

    /** The folder a class of each type is expected in. What follows it is the class's own folders. */
    private const HOME = ['resource' => 'Models', 'page' => 'Pages', 'widget' => 'Widgets'];

    public function __construct(
        private readonly PackageLocator $packages,
    ) {}

    public function key(Entity $entity, string $ability): string
    {
        if ($entity->key !== null) {
            // A pinned base stands in for prefix, folders and name, as written.
            return $this->fill(['folders' => '', 'model' => $entity->key, 'ability' => $ability]);
        }

        $class = $entity->type === EntityType::Resource ? ($entity->model ?? $entity->class) : $entity->class;
        $home = $entity->type === EntityType::Resource && $entity->model === null ? 'Resources' : self::HOME[$entity->type->value];
        $located = $this->packages->locate($class);

        $segments = explode('\\', $class);
        $name = array_pop($segments);
        $position = array_search($home, array_reverse($segments, true), true);

        $folders = match (true) {
            $position !== false => array_slice($segments, $position + 1),
            $located['root'] !== null => array_slice($segments, substr_count($located['root'], '\\')),
            default => [],
        };

        if ($located['package'] !== null) {
            array_unshift($folders, substr($located['package'], strpos($located['package'], '/') + 1));
        }

        return $this->fill([
            'folders' => implode('.', array_map($this->cased(...), $folders)),
            'model' => $this->cased($name),
            'ability' => $ability,
        ]);
    }

    /**
     * What is wrong with the two settings, as [field, expected] pairs. A
     * setting that fails is read as its default.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function problems(): array
    {
        $problems = [];

        if (! is_array(config('fin-protector.keys'))) {
            return [['keys', 'array']];
        }

        $format = config('fin-protector.keys.format');
        $case = config('fin-protector.keys.case');

        if ($format !== null && ! $this->works($format)) {
            $problems[] = ['keys.format', 'a template with {model} and {ability}, and no placeholder but {folders}'];
        }

        if ($case !== null && ! in_array($case, self::CASES, true)) {
            $problems[] = ['keys.case', implode(', ', self::CASES)];
        }

        return $problems;
    }

    private function works(mixed $format): bool
    {
        if (! is_string($format)) {
            return false;
        }

        preg_match_all('/\{([^{}]*)\}/', $format, $matches);

        return array_diff($matches[1], self::PLACEHOLDERS) === []
            && in_array('model', $matches[1], true)
            && in_array('ability', $matches[1], true);
    }

    /**
     * @param  array{folders: string, model: string, ability: string}  $parts
     */
    private function fill(array $parts): string
    {
        $format = config('fin-protector.keys.format');
        $format = $this->works($format) ? $format : self::DEFAULT_FORMAT;

        // Even places hold the text between placeholders, odd places a placeholder's name.
        $tokens = preg_split('/\{('.implode('|', self::PLACEHOLDERS).')\}/', $format, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $key = '';

        for ($index = 0; $index < count($tokens); $index++) {
            if ($index % 2 === 0) {
                $key .= $tokens[$index];

                continue;
            }

            if ($parts[$tokens[$index]] !== '') {
                $key .= $parts[$tokens[$index]];

                continue;
            }

            // An empty part takes the text after it along, or the text before it when it is the last part.
            if (isset($tokens[$index + 2])) {
                $tokens[$index + 1] = '';
            } else {
                $key = substr($key, 0, strlen($key) - strlen($tokens[$index - 1]));
            }
        }

        return $key;
    }

    private function cased(string $name): string
    {
        $case = config('fin-protector.keys.case');
        $studly = Str::studly($name);

        return match (in_array($case, self::CASES, true) ? $case : self::DEFAULT_CASE) {
            'snake' => Str::snake($studly),
            'camel' => Str::camel($studly),
            'pascal' => $studly,
            default => Str::kebab($studly),
        };
    }
}

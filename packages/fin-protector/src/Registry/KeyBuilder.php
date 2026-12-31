<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;
use Illuminate\Support\Str;

/**
 * Builds a key from the config's template and its two case settings. A
 * resource's key follows its model, a page's or widget's its own class.
 */
final class KeyBuilder implements BuildsPermissionKeys
{
    public const DEFAULT_FORMAT = '{folders}.{model}.{ability}';

    public const DEFAULT_CASE = 'kebab';

    public const CASES = ['kebab', 'snake', 'camel', 'pascal'];

    /** The ability a panel's access permission is built with. */
    public const PANEL_ABILITY = 'access';

    private const PLACEHOLDERS = ['folders', 'model', 'ability'];

    /** The folder a class of each type is expected in. What follows it is the class's own folders. */
    private const HOME = ['resource' => 'Models', 'page' => 'Pages', 'widget' => 'Widgets'];

    public function __construct(
        private readonly PackageLocator $packages,
    ) {}

    public function key(Entity $entity, string $ability): string
    {
        // The ability takes its own case wherever a key is built from the template, under a pinned base too.
        $ability = $this->abilityCased($ability);

        if ($entity->key !== null) {
            // A pinned base stands in for prefix, folders and name, as written.
            return $this->fill([], $entity->key, $ability);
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

        return $this->fill(array_map($this->cased(...), $folders), $this->cased($name), $ability);
    }

    /**
     * The key of a panel's access permission: the panel as the name and
     * access as the ability, with no folders, under the template and the two
     * case settings. So admin gives admin-panel.access as the settings ship.
     */
    public function panel(string $id): string
    {
        return $this->fill([], $this->cased($id.' panel'), $this->abilityCased(self::PANEL_ABILITY));
    }

    /**
     * What is wrong with the three settings, as [field, expected] pairs. A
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
        $abilityCase = config('fin-protector.keys.ability_case');

        if ($format !== null && ! $this->works($format)) {
            $problems[] = ['keys.format', 'a template with {model} and {ability}, and no placeholder but {folders}'];
        }

        if ($case !== null && ! in_array($case, self::CASES, true)) {
            $problems[] = ['keys.case', implode(', ', self::CASES)];
        }

        if ($abilityCase !== null && ! in_array($abilityCase, self::CASES, true)) {
            $problems[] = ['keys.ability_case', implode(', ', self::CASES)];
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
     * Folders are joined with the text that follows {folders} in the
     * template. When the template ends with {folders} nothing follows, and
     * they are joined with the text before it.
     *
     * @param  list<string>  $folders
     */
    private function fill(array $folders, string $model, string $ability): string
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

            $isLast = ! isset($tokens[$index + 2]);
            $endsTemplate = $isLast && $tokens[$index + 1] === '';

            $part = match ($tokens[$index]) {
                'folders' => implode($endsTemplate ? $tokens[$index - 1] : $tokens[$index + 1], $folders),
                'model' => $model,
                default => $ability,
            };

            if ($part !== '') {
                $key .= $part;

                continue;
            }

            // An empty part takes the text after it along, or the text before it when it is the last part.
            if ($isLast) {
                $key = substr($key, 0, strlen($key) - strlen($tokens[$index - 1]));
            } else {
                $tokens[$index + 1] = '';
            }
        }

        return $key;
    }

    private function cased(string $name): string
    {
        $case = config('fin-protector.keys.case');

        return $this->inCase(in_array($case, self::CASES, true) ? $case : self::DEFAULT_CASE, $name);
    }

    /**
     * Left out, or set to something that is none of the four, the ability
     * stays as Laravel writes it. So does an ability with no word in it,
     * since its case would leave nothing of it and the key would name the
     * model alone.
     */
    private function abilityCased(string $ability): string
    {
        $case = config('fin-protector.keys.ability_case');

        if (! in_array($case, self::CASES, true)) {
            return $ability;
        }

        $cased = $this->inCase($case, $ability);

        return $cased === '' ? $ability : $cased;
    }

    private function inCase(string $case, string $name): string
    {
        $studly = Str::studly($name);

        return match ($case) {
            'snake' => Str::snake($studly),
            'camel' => Str::camel($studly),
            'pascal' => $studly,
            default => Str::kebab($studly),
        };
    }
}

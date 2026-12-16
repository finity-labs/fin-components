<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Editor;

use FinityLabs\FinProtector\Data\Collision;
use FinityLabs\FinProtector\Data\Permission;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Support\Arr;

/**
 * What the notice says about each collision: the sentence for the admin,
 * which is about the boxes, the class names for the small print under it,
 * and the line for the developer, which is about the fix. A collision
 * carries a type, keys, sources and models, and the wording is made here
 * from those four.
 */
final class CollisionLines
{
    private const LINES = 'fin-protector::editor.collisions.';

    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly PermissionTree $tree,
    ) {}

    /**
     * One entry per collision, in the registry's order. `line` and `fix`
     * are translation keys. `line` is a choice by `count`, and both take
     * `parameters`.
     *
     * @return list<array{line: string, count: int, parameters: array<string, string>, sources: list<string>, fix: string}>
     */
    public function all(): array
    {
        $rows = $this->rows();
        $permissions = $this->registry->permissions();

        return array_map(fn (Collision $collision): array => $this->line($collision, $rows, $permissions), $this->registry->collisions());
    }

    /**
     * The entries of all() about a key that is drawn for this guard, as a
     * box a role on it can tick or as a disabled one. A collision among
     * keys only another guard is offered says nothing to this guard's role.
     *
     * @return list<array{line: string, count: int, parameters: array<string, string>, sources: list<string>, fix: string}>
     */
    public function for(string $guard): array
    {
        $drawn = array_fill_keys([...$this->tree->offered($guard), ...array_map(strval(...), array_keys($this->tree->disabled($guard)))], true);
        $rows = $this->rows();
        $permissions = $this->registry->permissions();
        $lines = [];

        foreach ($this->registry->collisions() as $collision) {
            if (array_filter($collision->keys, fn (string $key): bool => isset($drawn[$key])) !== []) {
                $lines[] = $this->line($collision, $rows, $permissions);
            }
        }

        return $lines;
    }

    /**
     * @param  array<string, array{label: string, type: string}>  $rows
     * @param  array<string, Permission>  $permissions
     *
     * @return array{line: string, count: int, parameters: array<string, string>, sources: list<string>, fix: string}
     */
    private function line(Collision $collision, array $rows, array $permissions): array
    {
        $key = $collision->keys[0];
        $sources = [];

        // The small print: the classes that offer the key, and "plugin:id" or "config" for a custom permission.
        foreach ($collision->keys as $spelling) {
            $sources = [...$sources, ...(isset($permissions[$spelling]) ? $permissions[$spelling]->sources : [])];
        }

        $sources = array_values(array_unique($sources));

        if ($collision->type === CollisionType::CaseOnly) {
            return [
                'line' => self::LINES.'case_only',
                'count' => count($collision->keys),
                'parameters' => ['keys' => $this->join($collision->keys)],
                'sources' => $sources,
                'fix' => self::LINES.'fix.case_only',
            ];
        }

        if ($collision->type === CollisionType::AbilityName) {
            // The name made from the class is a guard no input reaches: every model here comes from an entry the registry described, and every described entry has a row. If that ever stops holding, the notice shows a plainer name and the page still opens.
            $models = array_map(fn (string $model): string => $rows[$model]['label'] ?? Text::headline(class_basename($model)), $collision->models);

            return [
                'line' => self::LINES.'ability_name',
                'count' => count($models),
                'parameters' => ['key' => $key, 'ability' => $this->abilityLabel($key, $collision->models), 'models' => $this->join($models)],
                'sources' => $sources,
                'fix' => self::LINES.'fix.ability_name',
            ];
        }

        // Two rows with one key are two boxes that move together. A custom permission that a class also builds has no box of its own where that class's row is drawn for the guard, and one of its own elsewhere.
        $hasCustom = array_filter($collision->sources, fn (string $source): bool => ! isset($rows[$source])) !== [];

        return [
            'line' => self::LINES.($hasCustom ? 'same_key_custom' : 'same_key'),
            'count' => count($collision->sources),
            'parameters' => ['key' => $key, 'names' => $this->join(array_map(fn (string $source): string => $this->name($source, $rows), $collision->sources))],
            'sources' => $sources,
            'fix' => self::LINES.'fix.same_key',
        ];
    }

    /**
     * Every claimant that has a row, under the name a collision knows it
     * by: a resource's model, or a page's or widget's own class.
     *
     * @return array<string, array{label: string, type: string}>
     */
    private function rows(): array
    {
        $rows = [];

        foreach ($this->registry->entities() as $entry) {
            $rows[$entry->entity->model ?? $entry->entity->class] ??= ['label' => $entry->label, 'type' => $entry->entity->type->value];
        }

        return $rows;
    }

    /**
     * @param  array<string, array{label: string, type: string}>  $rows
     */
    private function name(string $source, array $rows): string
    {
        if (isset($rows[$source])) {
            return $this->text('names.'.$rows[$source]['type'], ['label' => $rows[$source]['label']]);
        }

        if (str_starts_with($source, 'plugin:')) {
            return $this->text('names.plugin', ['plugin' => substr($source, 7)]);
        }

        // The last name is the same kind of guard: a source is a row, a plugin or the config.
        return $source === 'config' ? $this->text('names.config') : Text::headline(class_basename($source));
    }

    /**
     * The ability's label as the first resource on one of the models words
     * it, or the name as words when no resource offers it.
     *
     * @param  list<string>  $models
     */
    private function abilityLabel(string $ability, array $models): string
    {
        foreach ($this->registry->entities() as $entry) {
            if (in_array($entry->entity->model, $models, true) && isset($entry->abilityLabels[$ability])) {
                return $entry->abilityLabels[$ability];
            }
        }

        return Text::headline($ability);
    }

    /**
     * @param  list<string>  $words
     */
    private function join(array $words): string
    {
        return Arr::join($words, $this->text('list.glue'), $this->text('list.last'));
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function text(string $line, array $replace = []): string
    {
        $text = __(self::LINES.$line, $replace);

        return is_string($text) ? $text : $line;
    }
}

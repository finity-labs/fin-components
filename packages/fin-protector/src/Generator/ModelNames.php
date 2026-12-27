<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Registry\PermissionRegistry;

/**
 * The names a model can be asked for by on the command line, and the one to
 * print where a line tells a developer what to type. It reads the registry
 * it is handed and nothing else.
 */
final class ModelNames
{
    /**
     * Every name a model can be asked for by, in lower case, with the
     * models it stands for: first the models with their resources, in the
     * registry's order, then each resource whose model class does not
     * exist, which is planned under its own class.
     *
     * @return array<string, array<string, true>>
     */
    public function known(PermissionRegistry $registry): array
    {
        $models = [];
        $alone = [];

        foreach ($registry->entities() as $entry) {
            if ($entry->entity->type !== EntityType::Resource) {
                continue;
            }

            if ($entry->entity->model === null) {
                $alone[] = $entry->entity->class;

                continue;
            }

            $models[$entry->entity->model][] = $entry->entity->class;
        }

        $known = [];

        foreach ($models as $model => $resources) {
            foreach ([(string) $model, ...$resources] as $class) {
                $known[self::spelled($class)][(string) $model] = true;
                $known[self::spelled(class_basename($class))][(string) $model] = true;
            }
        }

        foreach ($alone as $class) {
            $known[self::spelled($class)][$class] = true;
            $known[self::spelled(class_basename($class))][$class] = true;
        }

        return $known;
    }

    /**
     * The name `generate` takes for the model: its short name where that
     * stands for this one model, else the full class name, without a leading
     * backslash. A model no resource shows has no name the command takes,
     * and is given by its full one.
     */
    public function shortest(string $model, PermissionRegistry $registry): string
    {
        $model = ltrim($model, '\\');
        $short = class_basename($model);
        $named = array_map('strval', array_keys($this->known($registry)[self::spelled($short)] ?? []));

        return count($named) === 1 && self::spelled($named[0]) === self::spelled($model) ? $short : $model;
    }

    /**
     * A name as it is compared: with backslashes, without a leading one,
     * in lower case.
     */
    public static function spelled(string $name): string
    {
        return strtolower(ltrim(str_replace('/', '\\', trim($name)), '\\'));
    }
}

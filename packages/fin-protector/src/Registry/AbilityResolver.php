<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use FinityLabs\FinProtector\Data\Declaration;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;

/**
 * Applies the layers in order. Each layer acts on what the one before left:
 * only, then except, then add. An exact key is taken per ability from the
 * last layer that gives one. Nothing here touches the framework.
 */
final class AbilityResolver
{
    /**
     * @param  class-string  $class
     * @param  list<string>  $base  what convention gives
     * @param  array<string, Declaration>  $layers  keyed by the layer's name, in order: class, config
     *
     * @return array{abilities: list<string>, labels: array<string, string>, keys: array<string, string>, findings: list<Finding>}
     */
    public function resolve(EntityType $type, string $class, array $base, array $layers): array
    {
        $abilities = array_values(array_unique($base));
        $labels = [];
        $keys = [];
        $keyLayers = [];
        $findings = [];

        foreach ($layers as $layer => $declaration) {
            foreach (['only' => $declaration->only, 'except' => $declaration->except] as $field => $list) {
                if ($list === null) {
                    continue;
                }

                if ($type !== EntityType::Resource) {
                    $findings[] = new Finding(FindingType::IneffectiveField, $class, ['layer' => $layer, 'field' => $field]);

                    continue;
                }

                foreach (array_diff($list, $abilities) as $unknown) {
                    $findings[] = new Finding(FindingType::UnknownAbility, $class, ['layer' => $layer, 'field' => $field, 'ability' => $unknown]);
                }

                $abilities = array_values($field === 'only'
                    ? array_intersect($abilities, $list)
                    : array_diff($abilities, $list));
            }

            foreach ($declaration->add ?? [] as $ability => $label) {
                if (! in_array($ability, $abilities, true)) {
                    $abilities[] = $ability;
                }

                if ($label !== null) {
                    $labels[$ability] = $label;
                }
            }

            // An exact key: per ability, the later layer wins.
            foreach ($declaration->keys ?? [] as $ability => $key) {
                $keys[$ability] = $key;
                $keyLayers[$ability] = $layer;
            }
        }

        // Checked against what the class ends up with, so a key for an ability a later layer adds still counts.
        foreach (array_diff(array_keys($keys), $abilities) as $unknown) {
            $findings[] = new Finding(FindingType::UnknownAbility, $class, ['layer' => $keyLayers[$unknown], 'field' => 'keys', 'ability' => $unknown]);
        }

        $offered = array_flip($abilities);

        return ['abilities' => $abilities, 'labels' => array_intersect_key($labels, $offered), 'keys' => array_intersect_key($keys, $offered), 'findings' => $findings];
    }
}

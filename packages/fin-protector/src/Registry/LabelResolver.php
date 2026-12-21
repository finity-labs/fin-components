<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use FinityLabs\FinProtector\Contracts\ResolvesLabels;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Support\Text;

/**
 * The labels an entry gets when nobody replaced this class.
 */
final class LabelResolver implements ResolvesLabels
{
    /**
     * Where Filament keeps its own word for each ability, and the English
     * word used when that line is missing.
     */
    public const ABILITIES = [
        'viewAny' => ['filament-panels::resources/pages/list-records.breadcrumb', 'List'],
        'view' => ['filament-actions::view.single.label', 'View'],
        'create' => ['filament-panels::resources/pages/create-record.breadcrumb', 'Create'],
        'update' => ['filament-actions::edit.single.label', 'Edit'],
        'delete' => ['filament-actions::delete.single.label', 'Delete'],
        'deleteAny' => ['filament-actions::delete.multiple.label', 'Delete selected'],
        'restore' => ['filament-actions::restore.single.label', 'Restore'],
        'restoreAny' => ['filament-actions::restore.multiple.label', 'Restore selected'],
        'forceDelete' => ['filament-actions::force-delete.single.label', 'Force delete'],
        'forceDeleteAny' => ['filament-actions::force-delete.multiple.label', 'Force delete selected'],
        'replicate' => ['filament-actions::replicate.single.label', 'Replicate'],
        'reorder' => ['filament-tables::table.actions.enable_reordering.label', 'Reorder records'],
    ];

    public function label(Entity $entity): string
    {
        if ($entity->label !== null) {
            return Text::translate($entity->label);
        }

        $label = match ($entity->type) {
            EntityType::Resource => $entity->model === null ? null : Text::plain($entity->class::getTitleCasePluralModelLabel()),
            EntityType::Page => Text::plain($entity->class::getNavigationLabel()),
            EntityType::Widget => null,
        };

        return $label ?? Text::headline(class_basename($entity->class));
    }

    public function description(Entity $entity): ?string
    {
        return $entity->description === null ? null : Text::translate($entity->description);
    }

    public function abilityLabel(Entity $entity, string $ability): string
    {
        // The last that has one wins: our English word or the headline, Filament's line, the config's map, the entry's own label.
        if (isset($entity->abilityLabels[$ability])) {
            return Text::translate($entity->abilityLabels[$ability]);
        }

        return $this->standardAbilityLabel($ability);
    }

    /**
     * The word for an ability that no entry labels itself, which heads the
     * ability's column in the editor: the config's map, else Filament's
     * line in the reader's language, else the English word. An ability
     * Filament does not have reads as its name in words.
     */
    public function standardAbilityLabel(string $ability): string
    {
        // Only an entry under a string key is read. PHP keeps a key made only of digits as a number, and problems() reports that entry.
        $labels = config('fin-protector.ability_labels');
        $configured = is_array($labels) ? (array_filter($labels, is_string(...), ARRAY_FILTER_USE_KEY)[$ability] ?? null) : null;

        if (is_string($configured) && $configured !== '') {
            return Text::translate($configured);
        }

        if (! isset(self::ABILITIES[$ability])) {
            return Text::headline($ability);
        }

        [$line, $english] = self::ABILITIES[$ability];
        $translated = __($line);

        return is_string($translated) && $translated !== $line ? $translated : $english;
    }

    /**
     * What is wrong with the map of ability labels, as [field, expected]
     * pairs. An entry that fails is left out.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function problems(): array
    {
        $configured = config('fin-protector.ability_labels');

        if (! is_array($configured)) {
            return [['ability_labels', 'array']];
        }

        $problems = [];

        foreach ($configured as $ability => $label) {
            if (! is_string($ability) || ! is_string($label) || $label === '') {
                $problems[] = ['ability_labels', 'ability => label'];
            }
        }

        return $problems;
    }

    public function customLabel(CustomPermission $permission): string
    {
        return $permission->label === null ? Text::headline($permission->key) : Text::translate($permission->label);
    }
}

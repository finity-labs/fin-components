<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use Filament\Support\Contracts\HasLabel;
use FinityLabs\FinProtector\Contracts\ResolvesGroups;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Support\Text;
use UnitEnum;

/**
 * The group an entry sits in when nobody replaced this class: the declared
 * group as written, else where Filament's own navigation puts the class. A
 * class from a package sits in its navigation group like the app's own,
 * and the editor names its package once over its rows.
 */
final class GroupResolver implements ResolvesGroups
{
    public function group(Entity $entity): ?string
    {
        if ($entity->group !== null) {
            return Text::translate($entity->group);
        }

        return $entity->type === EntityType::Widget
            ? Text::translate('filament-panels::pages/dashboard.title')
            : $this->navigationGroup($entity->class);
    }

    /**
     * The navigation group of a resource or page, and the label of its
     * cluster when it has none.
     *
     * @param  class-string  $class
     */
    private function navigationGroup(string $class): ?string
    {
        $group = $class::getNavigationGroup();

        if ($group instanceof UnitEnum) {
            // As Filament labels an enum group: its own label, else the case's name.
            return ($group instanceof HasLabel ? Text::plain($group->getLabel()) : null) ?? $group->name;
        }

        if (is_string($group) && $group !== '') {
            return Text::translate($group);
        }

        $cluster = $class::getCluster();

        return $cluster === null ? null : Text::plain($cluster::getNavigationLabel());
    }
}

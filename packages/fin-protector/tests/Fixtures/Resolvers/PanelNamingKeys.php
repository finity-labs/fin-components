<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Data\Entity;

/**
 * A host's key builder that names the panel: the one that is current while
 * it is asked, and the one the entry is for.
 */
final class PanelNamingKeys implements BuildsPermissionKeys
{
    public function key(Entity $entity, string $ability): string
    {
        return implode('/', [Filament::getCurrentPanel()?->getId() ?? 'none', $entity->panel, class_basename($entity->class), $ability]);
    }
}

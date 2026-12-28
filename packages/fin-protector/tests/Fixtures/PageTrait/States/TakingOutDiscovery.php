<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Billing\Pages\Exporting;

/**
 * An app's own discovery, which takes the added ability of one page out of
 * the editor. The trait on that page cannot see it.
 */
final class TakingOutDiscovery implements DiscoversPermissions
{
    public function __construct(
        private readonly PanelDiscovery $default,
    ) {}

    public function discover(): DiscoveryResult
    {
        $result = $this->default->discover();

        return $result->with(entities: array_map(
            static fn (Entity $entity): Entity => $entity->class === Exporting::class ? $entity->with(abilities: ['view']) : $entity,
            $result->entities,
        ));
    }
}

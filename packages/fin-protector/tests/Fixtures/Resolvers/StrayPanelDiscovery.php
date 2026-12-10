<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;

/**
 * A host's discovery that wraps the package's own and returns one entry
 * more, on a panel no provider registers.
 */
final class StrayPanelDiscovery implements DiscoversPermissions
{
    public function __construct(
        private readonly PanelDiscovery $default,
    ) {}

    public function discover(): DiscoveryResult
    {
        $result = $this->default->discover();
        $entities = $result->entities;

        foreach ($result->entities as $entity) {
            if ($entity->class === OrderResource::class) {
                $entities[] = $entity->with(panel: 'backstage', keys: ['view' => 'backstage.order.view']);
            }
        }

        return $result->with(entities: $entities);
    }
}

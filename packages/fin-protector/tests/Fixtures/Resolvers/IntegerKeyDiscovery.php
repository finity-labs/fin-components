<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;

/**
 * A host's discovery that hands over an exact key as a number and not as
 * the text of that number.
 */
final class IntegerKeyDiscovery implements DiscoversPermissions
{
    public function __construct(
        private readonly PanelDiscovery $default,
    ) {}

    public function discover(): DiscoveryResult
    {
        $result = $this->default->discover();
        $entities = [];

        foreach ($result->entities as $entity) {
            if ($entity->class === ThingResource::class) {
                $entity = $entity->with(keys: ['view' => 123]);
            }

            $entities[] = $entity;
        }

        return $result->with(entities: $entities);
    }
}

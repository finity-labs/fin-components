<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use stdClass;

/**
 * A host's discovery that hands over abilities that are no text: a list, a
 * float, a boolean, null and an object, after the entry's own.
 */
final class NonStringAbilitiesDiscovery implements DiscoversPermissions
{
    public function __construct(
        private readonly PanelDiscovery $default,
    ) {}

    public function discover(): DiscoveryResult
    {
        $result = $this->default->discover();
        $entities = [];

        foreach ($result->entities as $entity) {
            if ($entity->class === OrderResource::class) {
                $entity = $entity->with(abilities: [...$entity->abilities, ['nested'], 1.5, true, null, new stdClass]);
            }

            $entities[] = $entity;
        }

        return $result->with(entities: $entities);
    }
}

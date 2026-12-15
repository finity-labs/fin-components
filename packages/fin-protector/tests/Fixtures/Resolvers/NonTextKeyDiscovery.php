<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use stdClass;

/**
 * A host's discovery that hands over exact keys that are no text: a float,
 * a boolean, a list, an object and null.
 */
final class NonTextKeyDiscovery implements DiscoversPermissions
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
                $entity = $entity->with(keys: ['view' => 1.5, 'create' => true, 'update' => ['a', 'b'], 'delete' => new stdClass, 'deleteAny' => null]);
            }

            $entities[] = $entity;
        }

        return $result->with(entities: $entities);
    }
}

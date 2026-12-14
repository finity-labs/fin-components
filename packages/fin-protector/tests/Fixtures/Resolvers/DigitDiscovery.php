<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;

/**
 * A host's discovery that hands over numbers: an exact key, an ability and
 * a custom permission, each made only of digits, and an ability PHP would
 * keep as a negative number.
 */
final class DigitDiscovery implements DiscoversPermissions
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
                $entity = $entity->with(abilities: [...$entity->abilities, '2025', '-5'], keys: ['viewAny' => '123']);
            }

            $entities[] = $entity;
        }

        return $result->with(entities: $entities, customPermissions: [...$result->customPermissions, '555' => new CustomPermission('555')]);
    }
}

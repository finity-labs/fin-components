<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;

/**
 * A host's discovery that hands over a list among the abilities of the
 * resource that shows a widget of its own.
 */
final class NonTextAbilitiesOnPostsDiscovery implements DiscoversPermissions
{
    public function __construct(
        private readonly PanelDiscovery $default,
    ) {}

    public function discover(): DiscoveryResult
    {
        $result = $this->default->discover();
        $entities = [];

        foreach ($result->entities as $entity) {
            if ($entity->class === PostResource::class) {
                $entity = $entity->with(abilities: [...$entity->abilities, ['nested']]);
            }

            $entities[] = $entity;
        }

        return $result->with(entities: $entities);
    }
}

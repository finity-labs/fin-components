<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;

/**
 * A host's discovery that wraps the package's own, as an app with keys of
 * an older scheme would write one: it drops one class, narrows another to
 * two abilities and gives those their old keys.
 */
final class RenamingDiscovery implements DiscoversPermissions
{
    public static int $runs = 0;

    public function __construct(
        private readonly PanelDiscovery $default,
    ) {}

    public function discover(): DiscoveryResult
    {
        self::$runs++;

        $result = $this->default->discover();
        $entities = [];

        foreach ($result->entities as $entity) {
            if ($entity->class === PostReviewResource::class) {
                continue;
            }

            if ($entity->class === PostResource::class) {
                $entity = $entity->with(abilities: ['viewAny', 'update'], keys: ['viewAny' => 'ViewAny:Post', 'update' => 'Update:Post']);
            }

            if ($entity->class === OrderResource::class) {
                $entity = $entity->with(keys: [...$entity->keys, 'viewAny' => 'ViewAny:Order']);
            }

            $entities[] = $entity;
        }

        return $result->with(entities: $entities);
    }
}

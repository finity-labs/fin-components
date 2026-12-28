<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\TopCustomers;

/**
 * A host's discovery that takes the view ability from one widget. The class
 * itself cannot: only and except do nothing there.
 */
final class NoViewDiscovery implements DiscoversPermissions
{
    public function __construct(
        private readonly PanelDiscovery $default,
    ) {}

    public function discover(): DiscoveryResult
    {
        $result = $this->default->discover();

        return $result->with(entities: array_map(fn (Entity $entity): Entity => $entity->class === TopCustomers::class ? $entity->with(abilities: ['refresh']) : $entity, $result->entities));
    }
}

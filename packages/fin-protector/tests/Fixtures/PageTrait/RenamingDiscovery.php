<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\StrictPage;

/**
 * An app's own discovery, which gives one page the key of an older scheme.
 * The trait on that page cannot see it.
 */
final class RenamingDiscovery implements DiscoversPermissions
{
    public function __construct(
        private readonly PanelDiscovery $default,
    ) {}

    public function discover(): DiscoveryResult
    {
        $result = $this->default->discover();

        return $result->with(entities: array_map(
            static fn (Entity $entity): Entity => $entity->class === StrictPage::class ? $entity->with(keys: ['view' => 'view_strict_page']) : $entity,
            $result->entities,
        ));
    }
}

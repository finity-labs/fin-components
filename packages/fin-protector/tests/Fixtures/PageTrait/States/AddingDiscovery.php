<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Widgets\HeaderStats;

/**
 * An app's own discovery, which gives a box to a widget no panel lists, with
 * a key of its own scheme.
 */
final class AddingDiscovery implements DiscoversPermissions
{
    public function __construct(
        private readonly PanelDiscovery $default,
    ) {}

    public function discover(): DiscoveryResult
    {
        $result = $this->default->discover();

        return $result->with(entities: [
            ...$result->entities,
            new Entity(type: EntityType::Widget, class: HeaderStats::class, panel: 'desk', abilities: ['view'], keys: ['view' => 'header_stats']),
        ]);
    }
}

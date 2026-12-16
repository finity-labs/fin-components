<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Options;

use Filament\Clusters\Cluster;

/**
 * A host's cluster for everything about access.
 */
final class AccessCluster extends Cluster
{
    protected static ?string $slug = 'access';
}

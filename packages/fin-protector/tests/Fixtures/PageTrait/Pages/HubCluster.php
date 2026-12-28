<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Clusters\Cluster;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A cluster with the trait.
 */
class HubCluster extends Cluster
{
    use RequiresPermission;
}

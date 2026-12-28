<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Clusters\Cluster;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A cluster with the trait.
 */
class Hub extends Cluster
{
    use RequiresPermission;
}

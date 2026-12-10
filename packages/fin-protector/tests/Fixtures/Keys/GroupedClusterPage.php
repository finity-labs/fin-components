<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Keys;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\SettingsCluster;
use UnitEnum;

/**
 * A page in a cluster that also has a navigation group of its own. It sits
 * outside the cluster's folder, so no panel finds it by itself.
 */
#[Permissions]
class GroupedClusterPage extends Page
{
    protected static ?string $cluster = SettingsCluster::class;

    protected static string|UnitEnum|null $navigationGroup = 'Finance';
}

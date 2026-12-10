<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\SettingsCluster;

/**
 * A page inside a cluster. Asks through the attribute and adds an ability.
 */
#[Permissions(add: ['save' => 'Save settings'])]
class GeneralSettings extends Page
{
    protected static ?string $cluster = SettingsCluster::class;
}

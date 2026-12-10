<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Asks with the bare attribute.
 */
#[Permissions]
class RevenueChart extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        return [];
    }
}

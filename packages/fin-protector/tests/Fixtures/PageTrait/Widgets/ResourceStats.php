<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A widget with the trait on a resource's list.
 */
class ResourceStats extends StatsOverviewWidget
{
    use RequiresPermission;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        return [Stat::make('resource-stats-drawn', 1)];
    }
}

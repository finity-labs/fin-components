<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A widget with the trait that no panel lists and only a view names.
 */
class LooseStats extends StatsOverviewWidget
{
    use RequiresPermission;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        return [Stat::make('loose-stats-drawn', 1)];
    }
}

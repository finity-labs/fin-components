<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A widget with the trait that the browser asks for after the page.
 */
class LazyStats extends StatsOverviewWidget
{
    use RequiresPermission;

    protected static bool $isLazy = true;

    protected function getStats(): array
    {
        return [Stat::make('lazy-stats-drawn', 1)];
    }
}

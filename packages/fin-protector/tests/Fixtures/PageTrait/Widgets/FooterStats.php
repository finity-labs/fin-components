<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A widget with the trait, below a page.
 */
class FooterStats extends StatsOverviewWidget
{
    use RequiresPermission;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        return [Stat::make('footer-stats-drawn', 1)];
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * A widget with the trait. A click leaves a row.
 */
class ClosedStats extends StatsOverviewWidget
{
    use RequiresPermission;

    protected static bool $isLazy = false;

    public function click(): void
    {
        Thing::create(['name' => 'click']);
    }

    protected function getStats(): array
    {
        return [Stat::make('closed-stats-drawn', 1)];
    }
}

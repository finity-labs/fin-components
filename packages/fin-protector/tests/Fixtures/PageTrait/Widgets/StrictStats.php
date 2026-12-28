<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A widget with a rule of its own beside the permission.
 */
class StrictStats extends StatsOverviewWidget
{
    use RequiresPermission;

    public static function canView(): bool
    {
        return static::hasPermission() && config('page-trait.rule', true);
    }

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        return [Stat::make('strict-stats-drawn', 1)];
    }
}

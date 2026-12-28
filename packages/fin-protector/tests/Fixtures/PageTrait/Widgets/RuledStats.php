<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * A base with a rule of its own and without the trait.
 */
abstract class RuledStats extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        return config('page-trait.rule', true);
    }

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        return [Stat::make('ruled-stats-drawn', 1)];
    }
}

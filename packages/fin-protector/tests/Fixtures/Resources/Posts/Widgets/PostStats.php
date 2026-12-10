<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets;

use Filament\Widgets\StatsOverviewWidget;

/**
 * Listed on PostResource::getWidgets() only, never on a panel. Asks through
 * a method.
 */
class PostStats extends StatsOverviewWidget
{
    public static function getPermissionLabel(): string
    {
        return 'Post statistics';
    }

    protected function getStats(): array
    {
        return [];
    }
}

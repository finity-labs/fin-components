<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Acme\Widgets;

use Filament\Widgets\StatsOverviewWidget;

/**
 * Stands in for a vendor widget, registered as a WidgetConfiguration. Asks
 * for nothing by itself; a config entry lists it.
 */
class StorageUsage extends StatsOverviewWidget
{
    public string $disk = 'local';

    protected function getStats(): array
    {
        return [];
    }
}

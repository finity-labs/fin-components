<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Resources;

use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Totals;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Unpaid;

/**
 * A resource's own page, which has no row.
 */
class ListBills extends ListRecords
{
    protected static string $resource = BillsResource::class;

    protected function getHeaderWidgets(): array
    {
        return [Unpaid::class, Totals::class];
    }
}

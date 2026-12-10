<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\Pages;

use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;
}

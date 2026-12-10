<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders;

use Filament\Resources\Resource;
use Filament\Resources\ResourceConfiguration;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\Pages\ListOrders;

/**
 * Registered twice on the staff panel, as two configurations. No
 * declaration.
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $configurationClass = ResourceConfiguration::class;

    public static function getPages(): array
    {
        return ['index' => ListOrders::route('/')];
    }
}

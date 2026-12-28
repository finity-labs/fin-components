<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Resources;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\TopCustomers;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Totals;

/**
 * Has no page. One of its two widgets has two permissions.
 */
#[Permissions(only: ['viewAny', 'delete'], add: ['send'], group: 'Money', label: 'Receipts')]
class ReceiptsResource extends Resource
{
    protected static ?string $model = Order::class;

    public static function getWidgets(): array
    {
        return [Totals::class, TopCustomers::class];
    }

    public static function getPages(): array
    {
        return [];
    }
}

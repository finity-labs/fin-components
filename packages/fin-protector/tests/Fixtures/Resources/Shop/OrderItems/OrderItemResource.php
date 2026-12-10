<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resources\Shop\OrderItems;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Shop\OrderItem;

/**
 * A resource on a model in a sub-folder, with a navigation group and
 * nothing declared.
 */
class OrderItemResource extends Resource
{
    protected static ?string $model = OrderItem::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Shop';
}

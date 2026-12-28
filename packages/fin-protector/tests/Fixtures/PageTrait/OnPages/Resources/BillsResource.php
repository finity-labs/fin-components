<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Resources;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Unpaid;

/**
 * Names one widget itself. Its page shows that one and another.
 */
#[Permissions(only: ['viewAny'], group: 'Money', label: 'Bills')]
class BillsResource extends Resource
{
    protected static ?string $model = Thing::class;

    public static function getWidgets(): array
    {
        return [Unpaid::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListBills::route('/')];
    }
}

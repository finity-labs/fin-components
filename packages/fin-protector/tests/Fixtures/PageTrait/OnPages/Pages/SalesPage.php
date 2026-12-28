<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Clock;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\TopCustomers;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Totals;

/**
 * Two boxes of its own and widgets above and below, one of them twice.
 */
#[Permissions(add: ['export' => 'Export'], group: 'Reports', label: 'Sales report')]
class SalesPage extends Page
{
    use RequiresPermission;

    protected function getHeaderWidgets(): array
    {
        return [Totals::class, Clock::class];
    }

    protected function getFooterWidgets(): array
    {
        return [TopCustomers::make(['limit' => 10]), Totals::class];
    }
}

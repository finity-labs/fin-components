<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Totals;

/**
 * Listed, and nothing asks for it. It shows a widget another page shows too.
 */
#[Permissions(group: 'Reports', label: 'Tax report')]
class TaxPage extends Page
{
    protected function getHeaderWidgets(): array
    {
        return [Totals::class];
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Visits;

/**
 * No permission of its own, in a group of the menu.
 */
class PlainPage extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected function getHeaderWidgets(): array
    {
        return [Visits::class];
    }
}

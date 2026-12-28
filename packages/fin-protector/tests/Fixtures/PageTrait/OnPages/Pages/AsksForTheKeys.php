<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Totals;

/**
 * Reads every permission to say what stands above it.
 */
class AsksForTheKeys extends Page
{
    protected function getHeaderWidgets(): array
    {
        return FinProtector::keys() === [] ? [] : [Totals::class];
    }
}

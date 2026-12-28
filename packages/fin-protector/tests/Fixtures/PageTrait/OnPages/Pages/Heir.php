<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;

use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Visits;

/**
 * Writes one of the two lists and has the other from a parent of the app's.
 */
class Heir extends TaxPage
{
    protected function getFooterWidgets(): array
    {
        return [Visits::class];
    }
}

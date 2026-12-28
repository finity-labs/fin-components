<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Totals;

/**
 * Says how often it was asked for its widgets.
 */
class CountsItself extends Page
{
    public static int $asked = 0;

    protected function getHeaderWidgets(): array
    {
        self::$asked++;

        return [Totals::class];
    }
}

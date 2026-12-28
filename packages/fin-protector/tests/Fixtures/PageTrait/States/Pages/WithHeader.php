<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Widgets\HeaderStats;

/**
 * The one place that names a widget with the trait.
 */
class WithHeader extends Page
{
    use RequiresPermission;

    protected function getHeaderWidgets(): array
    {
        return [HeaderStats::class];
    }
}

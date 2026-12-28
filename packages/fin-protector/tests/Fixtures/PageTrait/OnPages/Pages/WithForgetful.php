<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Forgetful;

/**
 * Closed itself, with a widget above it that is open.
 */
class WithForgetful extends Page
{
    use RequiresPermission;

    protected function getHeaderWidgets(): array
    {
        return [Forgetful::class];
    }
}

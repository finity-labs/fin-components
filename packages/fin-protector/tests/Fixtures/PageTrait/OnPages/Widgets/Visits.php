<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait, on a widget only a page with no permission shows.
 */
class Visits extends Widget
{
    use RequiresPermission;
}

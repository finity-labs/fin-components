<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait, on a widget a resource names.
 */
class Unpaid extends Widget
{
    use RequiresPermission;
}

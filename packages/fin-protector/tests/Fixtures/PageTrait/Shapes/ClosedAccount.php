<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Widgets\AccountWidget;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait on a widget of Filament's.
 */
class ClosedAccount extends AccountWidget
{
    use RequiresPermission;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait, on a widget no panel and no resource lists.
 */
class HeaderStats extends Widget
{
    use RequiresPermission;
}

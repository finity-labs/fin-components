<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets;

use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The rule is the parent's, the trait is the child's.
 */
class ChildOfRuledStats extends RuledStats
{
    use RequiresPermission;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The rule is the parent's, the trait is the child's.
 */
class ChildOfRuled extends RuledPage
{
    use RequiresPermission;
}

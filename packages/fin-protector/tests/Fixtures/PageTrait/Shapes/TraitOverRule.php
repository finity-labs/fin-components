<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The rule is the parent's, the trait is the child's.
 */
class TraitOverRule extends HasRule
{
    use RequiresPermission;
}

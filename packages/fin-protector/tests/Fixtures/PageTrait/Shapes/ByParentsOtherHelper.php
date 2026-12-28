<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * It asks the parent's hasPermission(), which is not the trait's.
 */
class ByParentsOtherHelper extends ByOtherHelper
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return parent::hasPermission();
    }
}

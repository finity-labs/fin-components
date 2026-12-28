<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * The parent's own method asks the trait, and is asked itself.
 */
class ByParentThatAsks extends ByStatic
{
    public static function canAccess(): bool
    {
        return parent::canAccess() && auth()->check();
    }
}

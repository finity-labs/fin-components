<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * The parent's rule handed on as it is.
 */
class HandsRuleOn extends HasRule
{
    public static function canAccess(): bool
    {
        return parent::canAccess();
    }
}

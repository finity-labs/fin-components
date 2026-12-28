<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * The parent's rule and one more.
 */
class AddsToRule extends HasRule
{
    public static function canAccess(): bool
    {
        return parent::canAccess() && auth()->check();
    }
}

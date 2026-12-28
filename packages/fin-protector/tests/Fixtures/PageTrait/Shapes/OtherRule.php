<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * A rule in a trait that is not the package's.
 */
trait OtherRule
{
    public static function canAccess(): bool
    {
        return auth()->check();
    }
}

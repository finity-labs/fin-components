<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * A method under the name of the trait's helper that is not the trait's.
 */
trait OtherHelper
{
    public static function hasPermission(string $ability = 'view'): bool
    {
        return true;
    }
}

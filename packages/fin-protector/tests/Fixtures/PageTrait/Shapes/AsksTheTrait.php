<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * A method in another trait that asks the package's.
 */
trait AsksTheTrait
{
    public static function canAccess(): bool
    {
        return static::hasPermission() && auth()->check();
    }
}

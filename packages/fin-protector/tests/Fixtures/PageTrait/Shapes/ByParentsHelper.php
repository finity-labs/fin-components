<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * Its own helper says yes to everybody, and the parent's is the trait's.
 */
class ByParentsHelper extends TraitAlone
{
    public static function hasPermission(string $ability = 'view'): bool
    {
        return true;
    }

    public static function canAccess(array $parameters = []): bool
    {
        return parent::hasPermission();
    }
}

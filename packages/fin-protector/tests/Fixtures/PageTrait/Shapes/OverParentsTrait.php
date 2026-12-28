<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * The trait is the parent's, and the child's rule hides it.
 */
class OverParentsTrait extends TraitAlone
{
    public static function canAccess(array $parameters = []): bool
    {
        return auth()->id() === 1;
    }
}

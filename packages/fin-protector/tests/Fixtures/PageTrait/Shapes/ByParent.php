<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * The parent has the trait, and is asked.
 */
class ByParent extends TraitAlone
{
    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && auth()->check();
    }
}

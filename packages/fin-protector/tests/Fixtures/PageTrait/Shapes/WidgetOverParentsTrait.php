<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * A widget whose rule hides the trait of its parent.
 */
class WidgetOverParentsTrait extends ClosedAccount
{
    public static function canView(mixed ...$parameters): bool
    {
        return auth()->id() === 1;
    }
}

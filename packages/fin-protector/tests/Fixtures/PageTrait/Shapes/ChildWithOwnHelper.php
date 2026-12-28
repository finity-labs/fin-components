<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * The parent's method asks hasPermission(), which is not the trait's any more on this one.
 */
class ChildWithOwnHelper extends ByStatic
{
    use OtherHelper;
}

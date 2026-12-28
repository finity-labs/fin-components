<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

/**
 * The parent's method asks for the ability of a constant, which is another one here.
 */
class ChildWithOwnConstant extends ByStaticConstant
{
    public const ABILITY = 'export';
}

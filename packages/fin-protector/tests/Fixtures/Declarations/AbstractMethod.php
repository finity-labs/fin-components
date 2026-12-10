<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

/**
 * A permission method with no body to call.
 */
abstract class AbstractMethod
{
    abstract public static function getPermissionGroup(): string;
}

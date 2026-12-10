<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

/**
 * A method name another package's contract puts on resources. It is not one
 * of the seven, so this class declares nothing.
 */
final class OtherPermissionMethod
{
    /** @return list<string> */
    public static function getPermissionPrefixes(): array
    {
        return ['view', 'update'];
    }
}

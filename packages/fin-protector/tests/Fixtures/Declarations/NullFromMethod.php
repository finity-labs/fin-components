<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * A method that answers null for a field the attribute also gives.
 */
#[Permissions(group: 'From attribute', label: 'From attribute')]
final class NullFromMethod
{
    public static function getPermissionGroup(): ?string
    {
        return null;
    }
}

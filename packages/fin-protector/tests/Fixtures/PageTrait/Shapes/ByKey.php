<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait's key, handed to can().
 */
class ByKey extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(static::permissionKey()) ?? false;
    }
}

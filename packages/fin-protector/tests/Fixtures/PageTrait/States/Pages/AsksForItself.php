<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * Its own key is made of its own key, so on a request the two ask each other.
 */
class AsksForItself extends Page
{
    use RequiresPermission;

    public static function getPermissionKey(): string
    {
        return 'made-of-'.static::permissionKey();
    }
}

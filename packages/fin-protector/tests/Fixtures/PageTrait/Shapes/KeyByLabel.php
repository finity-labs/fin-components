<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The key of the ability behind its label.
 */
class KeyByLabel extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(static::permissionKey(ability: 'view')) ?? false;
    }
}

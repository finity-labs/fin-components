<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * It asks for the key of another page.
 */
class AnotherPagesKey extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(TraitAlone::permissionKey()) ?? false;
    }
}

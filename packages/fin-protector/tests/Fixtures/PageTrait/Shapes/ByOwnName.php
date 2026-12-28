<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait by the class's own name.
 */
class ByOwnName extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return ByOwnName::hasPermission('view');
    }
}

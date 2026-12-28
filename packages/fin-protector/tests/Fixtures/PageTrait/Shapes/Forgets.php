<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A rule beside the trait that never asks it.
 */
class Forgets extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return auth()->id() === 1;
    }
}

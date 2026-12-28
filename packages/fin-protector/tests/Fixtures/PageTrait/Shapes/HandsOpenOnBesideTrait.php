<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * Filament's own yes handed on, beside the trait.
 */
class HandsOpenOnBesideTrait extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return parent::canAccess();
    }
}

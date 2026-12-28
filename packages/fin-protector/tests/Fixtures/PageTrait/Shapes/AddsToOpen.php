<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;

/**
 * A rule beside Filament's own yes.
 */
class AddsToOpen extends Page
{
    public static function canAccess(): bool
    {
        return parent::canAccess() && auth()->id() === 1;
    }
}

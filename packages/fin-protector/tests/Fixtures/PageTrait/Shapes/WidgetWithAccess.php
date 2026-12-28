<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Widgets\Widget;

/**
 * Nobody asks canAccess() of a widget.
 */
class WidgetWithAccess extends Widget
{
    public static function canAccess(): bool
    {
        return auth()->id() === 1;
    }
}

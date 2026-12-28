<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Widgets\Widget;

/**
 * A widget with a rule of its own.
 */
class WidgetWithRule extends Widget
{
    public static function canView(): bool
    {
        return auth()->id() === 1;
    }
}

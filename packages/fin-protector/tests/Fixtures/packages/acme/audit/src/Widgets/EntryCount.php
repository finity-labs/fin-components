<?php

declare(strict_types=1);

namespace Acme\Audit\Widgets;

use Filament\Widgets\Widget;

/**
 * A widget of a third-party package.
 */
class EntryCount extends Widget
{
    public static function getPermissionLabel(): string
    {
        return 'Entries';
    }
}

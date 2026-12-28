<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;

use Filament\Pages\Dashboard;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Pinned;

/**
 * A dashboard with a list of its own.
 */
class Board extends Dashboard
{
    use RequiresPermission;

    protected static string $routePath = 'board';

    protected static ?string $navigationLabel = 'Board';

    public function getWidgets(): array
    {
        return [Pinned::class];
    }
}

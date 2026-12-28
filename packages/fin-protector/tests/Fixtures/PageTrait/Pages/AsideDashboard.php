<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Dashboard;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * An app's own dashboard that was moved from the panel's root.
 */
class AsideDashboard extends Dashboard
{
    use RequiresPermission;

    protected static string $routePath = '/dashboard';
}

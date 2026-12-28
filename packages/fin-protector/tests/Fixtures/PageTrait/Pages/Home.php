<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Dashboard;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The panel's own dashboard, with the trait.
 */
class Home extends Dashboard
{
    use RequiresPermission;

    protected static string $routePath = '/';
}

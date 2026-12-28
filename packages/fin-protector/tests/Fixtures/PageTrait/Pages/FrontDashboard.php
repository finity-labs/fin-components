<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Dashboard;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * An app's own dashboard where Filament has it, at the panel's root.
 */
class FrontDashboard extends Dashboard
{
    use RequiresPermission;
}

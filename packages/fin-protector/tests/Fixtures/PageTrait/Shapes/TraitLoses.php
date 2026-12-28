<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * Two traits with the method, and the other one is in force.
 */
class TraitLoses extends Page
{
    use OtherRule, RequiresPermission {
        OtherRule::canAccess insteadof RequiresPermission;
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * Two traits with the method, and the package's is in force.
 */
class TraitWins extends Page
{
    use OtherRule, RequiresPermission {
        RequiresPermission::canAccess insteadof OtherRule;
    }
}

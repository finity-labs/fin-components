<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The method in force is another trait's, and it asks.
 */
class ByOtherTrait extends Page
{
    use AsksTheTrait, RequiresPermission {
        AsksTheTrait::canAccess insteadof RequiresPermission;
    }
}

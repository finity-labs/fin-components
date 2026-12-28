<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait, on a page of the second panel alone.
 */
class OnCounter extends Page
{
    use RequiresPermission;
}

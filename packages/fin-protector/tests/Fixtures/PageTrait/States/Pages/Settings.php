<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * One of three pages of one name, each in a folder Pages, so each has the key
 * settings.view.
 */
class Settings extends Page
{
    use RequiresPermission;
}

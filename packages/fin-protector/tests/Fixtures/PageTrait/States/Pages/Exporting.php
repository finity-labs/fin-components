<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait, and an ability of its own beside view.
 */
#[Permissions(add: ['export' => 'Export'])]
class Exporting extends Page
{
    use RequiresPermission;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Billing\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * Its view key is its own. Its export key is that of the page of the same name.
 */
#[Permissions(add: ['export' => 'Export'], keys: ['view' => 'billing-exports.view'])]
class Exporting extends Page
{
    use RequiresPermission;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait, with a key that can be no permission.
 */
#[Permissions(keys: ['view' => '2024'])]
class DigitKey extends Page
{
    use RequiresPermission;
}

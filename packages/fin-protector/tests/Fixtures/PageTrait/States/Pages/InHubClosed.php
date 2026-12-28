<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * In the closed cluster, with the trait itself.
 */
class InHubClosed extends Page
{
    use RequiresPermission;

    protected static ?string $cluster = Hub::class;
}

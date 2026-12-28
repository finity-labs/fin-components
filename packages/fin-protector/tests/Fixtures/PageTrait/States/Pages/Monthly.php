<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait, on a page a panel has as a configuration.
 */
class Monthly extends Page
{
    use RequiresPermission;

    protected static ?string $configurationClass = PageConfiguration::class;
}

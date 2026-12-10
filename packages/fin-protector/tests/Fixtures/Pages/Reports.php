<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Pages;

use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;

/**
 * Registered only as a configuration. Asks through a method.
 */
class Reports extends Page
{
    protected static ?string $configurationClass = PageConfiguration::class;

    public static function getPermissionGroup(): string
    {
        return 'Reporting';
    }
}

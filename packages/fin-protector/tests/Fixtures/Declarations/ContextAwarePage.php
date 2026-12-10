<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Facades\Filament;
use Filament\Pages\Page;

/**
 * Its declaration says which panel and which configuration keys were current
 * while it was read.
 */
class ContextAwarePage extends Page
{
    public static function getPermissionGroup(): string
    {
        return Filament::getCurrentOrDefaultPanel()->getId();
    }

    public static function getPermissionDescription(): string
    {
        return 'resource key: '.var_export(Filament::getCurrentResourceConfigurationKey(), true)
            .', page key: '.var_export(Filament::getCurrentPageConfigurationKey(), true);
    }
}

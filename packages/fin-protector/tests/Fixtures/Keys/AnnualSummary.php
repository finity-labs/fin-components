<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Keys;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * A page whose navigation label is not its class name as words.
 */
#[Permissions]
class AnnualSummary extends Page
{
    public static function getNavigationLabel(): string
    {
        return 'Year in review';
    }
}

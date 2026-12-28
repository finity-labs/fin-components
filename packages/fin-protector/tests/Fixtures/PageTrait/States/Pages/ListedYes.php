<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Listed, and its own method lets everybody in.
 */
#[Permissions]
class ListedYes extends Page
{
    public static function canAccess(): bool
    {
        return true;
    }
}

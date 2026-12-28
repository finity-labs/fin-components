<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Listed, with a rule of its own that names no key.
 */
#[Permissions]
class ListedRule extends Page
{
    public static function canAccess(): bool
    {
        return auth()->id() === 1;
    }
}

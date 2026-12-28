<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Listed, and its own method asks for the key by its text.
 */
#[Permissions]
class ListedByKey extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->can('listed-by-key.view') ?? false;
    }
}

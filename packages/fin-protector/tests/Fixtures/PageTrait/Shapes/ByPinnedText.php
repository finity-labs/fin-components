<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * The key is pinned on the class, and its own method names it.
 */
#[Permissions(key: 'monthly')]
class ByPinnedText extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->can('monthly.view') ?? false;
    }
}

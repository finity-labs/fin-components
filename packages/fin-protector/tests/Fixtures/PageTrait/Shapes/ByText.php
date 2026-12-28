<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;

/**
 * The key written out, and no trait.
 */
class ByText extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->can('fixtures.page-trait.shapes.by-text.view') ?? false;
    }
}

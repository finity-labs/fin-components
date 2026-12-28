<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;

/**
 * A known limit: the key is written in a constant, and the method names that.
 */
class KeyInConstant extends Page
{
    public const KEY = 'fixtures.page-trait.shapes.key-in-constant.view';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(self::KEY) ?? false;
    }
}

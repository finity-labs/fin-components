<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;

/**
 * It asks a method called hasPermission() that is not the trait's.
 */
class ByOtherHelper extends Page
{
    use OtherHelper;

    public static function canAccess(): bool
    {
        return static::hasPermission();
    }
}

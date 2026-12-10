<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Keys;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;
use RuntimeException;
use UnitEnum;

/**
 * Throws when asked where it sits and what it is called. Its declared
 * label names a whole language file.
 */
#[Permissions(description: 'validation')]
class BrokenTexts extends Page
{
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        throw new RuntimeException('group failed');
    }

    public static function getNavigationLabel(): string
    {
        throw new RuntimeException('label failed');
    }
}

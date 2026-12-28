<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The ability in a constant that a child can change.
 */
class ByStaticConstant extends Page
{
    use RequiresPermission;

    public const ABILITY = 'view';

    public static function canAccess(): bool
    {
        return static::hasPermission(static::ABILITY);
    }
}

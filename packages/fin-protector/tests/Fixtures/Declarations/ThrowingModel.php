<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use RuntimeException;

/**
 * Throws when asked for its model.
 */
class ThrowingModel extends Resource
{
    public static function getModel(): string
    {
        throw new RuntimeException('model failed');
    }
}

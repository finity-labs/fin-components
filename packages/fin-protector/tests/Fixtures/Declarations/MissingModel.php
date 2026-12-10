<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;

/**
 * Points at a model class that does not exist.
 */
class MissingModel extends Resource
{
    protected static ?string $model = 'Nowhere\\Models\\Ghost';
}

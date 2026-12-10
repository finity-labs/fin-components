<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;

/**
 * Sets no model, so Filament guesses a class name from the resource's own.
 */
class UnsetModel extends Resource {}

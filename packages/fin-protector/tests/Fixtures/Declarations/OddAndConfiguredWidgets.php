<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Acme\Audit\Widgets\EntryCount;
use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\Reports;
use stdClass;

/**
 * Lists one widget through a configuration, then four things that are no
 * class name, then one widget by its name. No other class shows either
 * widget.
 */
class OddAndConfiguredWidgets extends Resource
{
    protected static ?string $model = Thing::class;

    public static function getWidgets(): array
    {
        return [Reports::make(['period' => 'month']), 123, null, [Reports::class], new stdClass, EntryCount::class];
    }
}

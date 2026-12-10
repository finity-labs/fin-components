<?php

declare(strict_types=1);

namespace Acme\Audit\Resources\Entries;

use Acme\Audit\Enums\NavigationGroup;
use Acme\Audit\Models\Entry;
use Acme\Audit\Widgets\EntryCount;
use Filament\Resources\Resource;
use UnitEnum;

/**
 * A resource of a third-party package, on the package's own model, under an
 * enum navigation group.
 */
class EntryResource extends Resource
{
    protected static ?string $model = Entry::class;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Help;

    public static function getWidgets(): array
    {
        return [EntryCount::class];
    }
}

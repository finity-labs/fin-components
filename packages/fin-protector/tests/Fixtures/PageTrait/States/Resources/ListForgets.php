<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Resources;

use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait on a resource's own page, hidden by a method of the page.
 */
class ListForgets extends ListRecords
{
    use RequiresPermission;

    protected static string $resource = ForgetsResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->id() === 1;
    }
}

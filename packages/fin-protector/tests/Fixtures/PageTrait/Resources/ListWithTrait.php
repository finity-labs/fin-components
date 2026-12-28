<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources;

use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait on a resource's own page.
 */
class ListWithTrait extends ListRecords
{
    use RequiresPermission;

    protected static string $resource = TraitPageResource::class;
}

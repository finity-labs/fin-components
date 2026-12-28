<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources;

use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\OpenStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\ResourceStats;

class ListThings extends ListRecords
{
    protected static string $resource = ThingsResource::class;

    protected function getHeaderWidgets(): array
    {
        return [ResourceStats::class, OpenStats::class];
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\Pages;

use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;

class ListThings extends ListRecords
{
    protected static string $resource = ThingResource::class;
}

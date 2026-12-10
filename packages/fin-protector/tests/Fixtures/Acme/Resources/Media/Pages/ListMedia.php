<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\Pages;

use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;

class ListMedia extends ListRecords
{
    protected static string $resource = MediaResource::class;
}

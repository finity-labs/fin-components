<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources;

use Filament\Resources\Pages\ListRecords;

class ListTraitThings extends ListRecords
{
    protected static string $resource = TraitResource::class;
}

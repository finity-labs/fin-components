<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages;

use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;

class ListRoleForms extends ListRecords
{
    protected static string $resource = RoleFormResource::class;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages;

use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\UserResource;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;
}

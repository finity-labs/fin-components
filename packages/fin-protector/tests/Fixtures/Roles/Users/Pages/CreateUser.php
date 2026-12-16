<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages;

use Filament\Resources\Pages\CreateRecord;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\UserResource;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;
}

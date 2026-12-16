<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages;

use Filament\Resources\Pages\EditRecord;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\UserResource;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages;

use Filament\Resources\Pages\CreateRecord;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;

class CreateRoleForm extends CreateRecord
{
    protected static string $resource = RoleFormResource::class;
}

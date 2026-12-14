<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages;

use Filament\Resources\Pages\EditRecord;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;

class EditRoleForm extends EditRecord
{
    protected static string $resource = RoleFormResource::class;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles\Pages;

use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Resources\Roles\Pages\Concerns\SavesInOneTransaction;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Resources\Roles\Schemas\RoleForm;
use Illuminate\Database\Eloquent\Model;

class CreateRole extends CreateRecord
{
    use SavesInOneTransaction;

    protected static string $resource = RoleResource::class;

    /**
     * The role resource in force on this panel: the host's own class where
     * the plugin names one.
     */
    public static function getResource(): string
    {
        return FinProtectorPlugin::roleResourceClass();
    }

    /**
     * With one guard among the panels the form has no guard field and sends
     * none, so the role gets the guard of the panel it is created in. Left
     * to spatie it gets the app's default guard, which is the panel's only
     * while the panel's auth middleware is Filament's own.
     *
     * @param  array<string, mixed>  $data
     *
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['guard_name'] ??= Filament::getAuthGuard();

        return $data;
    }

    /**
     * The name is checked once more on the role as it was stored, inside
     * the page's transaction.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $role = parent::handleRecordCreation($data);

        RoleForm::assertNameIsFree($role, 'data.name');

        return $role;
    }
}

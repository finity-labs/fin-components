<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles\Pages;

use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Resources\Roles\Pages\Concerns\SavesInOneTransaction;
use FinityLabs\FinProtector\Resources\Roles\RoleActions;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Resources\Roles\Schemas\RoleForm;
use Illuminate\Database\Eloquent\Model;

class EditRole extends EditRecord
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

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            RoleActions::duplicate(),
            RoleActions::delete(),
        ];
    }

    /**
     * The name is checked once more on the role as it was stored, inside
     * the page's transaction.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $role = parent::handleRecordUpdate($record, $data);

        RoleForm::assertNameIsFree($role, 'data.name');

        return $role;
    }
}

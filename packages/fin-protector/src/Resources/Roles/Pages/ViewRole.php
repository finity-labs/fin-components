<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Resources\Roles\RoleActions;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;

class ViewRole extends ViewRecord
{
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
            EditAction::make(),
            RoleActions::duplicate(),
        ];
    }
}

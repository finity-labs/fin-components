<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;

class ListRoles extends ListRecords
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
            CreateAction::make(),
        ];
    }
}

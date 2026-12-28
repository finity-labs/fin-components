<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Infolists\Components\PermissionsEntry;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use Illuminate\Database\Eloquent\Model;

/**
 * The role's view page: its name, its guard, how many users hold it and
 * when it was last changed, and its permissions, shown and not edited. For
 * the super admin role a notice stands in place of the permissions: what it
 * holds decides nothing while the config names it.
 */
final class RoleInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Callout::make(__('fin-protector::roles.super_admin.heading'))
                ->description(__('fin-protector::roles.super_admin.description'))
                ->info()
                ->visible(static fn (Model $record): bool => SuperAdmin::isRole($record)),
            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('name')
                    ->label(__('fin-protector::roles.form.name')),
                TextEntry::make('guard_name')
                    ->label(__('fin-protector::roles.form.guard'))
                    ->helperText(__('fin-protector::roles.form.guard_fixed')),
                TextEntry::make('users_count')
                    ->label(__('fin-protector::roles.table.users'))
                    ->state(static fn (Model $record): int => FinProtectorPlugin::roleResourceClass()::holderCount($record)),
                TextEntry::make('updated_at')
                    ->label(__('fin-protector::roles.table.updated_at'))
                    ->dateTime(),
            ]),
            PermissionsEntry::make('permissions')
                ->label(__('fin-protector::roles.table.permissions'))
                ->hidden(static fn (Model $record): bool => SuperAdmin::isRole($record)),
        ]);
    }
}

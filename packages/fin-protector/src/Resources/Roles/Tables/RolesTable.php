<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles\Tables;

use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Resources\Roles\RoleActions;
use Illuminate\Database\Eloquent\Builder;

final class RolesTable
{
    public static function configure(Table $table): Table
    {
        // Counted at most once per table, which is once per request, and again after a delete: that request draws its table once the role is gone.
        $guards = null;
        $hasGuards = static function () use (&$guards): bool {
            return ($guards ??= FinProtectorPlugin::roleResourceClass()::getEloquentQuery()->distinct()->count('guard_name')) > 1;
        };

        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => FinProtectorPlugin::roleResourceClass()::withHolderCount($query))
            ->emptyStateHeading(static fn (): ?string => FinProtectorPlugin::roleResourceClass()::refusesTeams() ? __('fin-protector::roles.teams.heading') : null)
            ->emptyStateDescription(static fn (): ?string => FinProtectorPlugin::roleResourceClass()::refusesTeams() ? __('fin-protector::roles.teams.description') : null)
            ->columns([
                // As stored: a role is named in code and in the database by this very text.
                TextColumn::make('name')
                    ->label(__('fin-protector::roles.table.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('guard_name')
                    ->label(__('fin-protector::roles.table.guard'))
                    // Filament asks a column whether it is visible many times per render.
                    ->visible($hasGuards),
                TextColumn::make('permissions_count')
                    ->label(__('fin-protector::roles.table.permissions'))
                    ->counts('permissions')
                    ->sortable(),
                TextColumn::make('users_count')
                    ->label(__('fin-protector::roles.table.users'))
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label(__('fin-protector::roles.table.updated_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                RoleActions::duplicate(),
                RoleActions::delete()->after(static function () use (&$guards): void {
                    $guards = null;
                }),
            ]);
    }
}

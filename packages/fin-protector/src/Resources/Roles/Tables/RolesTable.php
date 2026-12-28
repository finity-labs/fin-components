<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles\Tables;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Resources\Roles\RoleActions;
use FinityLabs\FinProtector\Resources\Roles\Schemas\RoleForm;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class RolesTable
{
    public static function configure(Table $table): Table
    {
        // Counted at most once per table, which is once per request, and again after a delete: that request draws its table once the role is gone.
        $guards = null;
        $hasGuards = static function () use (&$guards): bool {
            return ($guards ??= FinProtectorPlugin::roleResourceClass()::getEloquentQuery()->distinct()->count('guard_name')) > 1;
        };

        // The keys the editor offers on each guard of the app's panels and on each guard a role is on, read once per table with one
        // query for the roles' guards. The tree builds a guard's once per request.
        $offered = null;
        $offeredOn = static function () use (&$offered): array {
            if ($offered === null) {
                $offered = [];
                $roleGuards = array_map(strval(...), FinProtectorPlugin::roleResourceClass()::getEloquentQuery()->distinct()->pluck('guard_name')->all());

                foreach (array_unique([...RoleForm::guards(), ...$roleGuards]) as $guard) {
                    $offered[$guard] = app(PermissionTree::class)->offered($guard);
                }
            }

            return $offered;
        };

        // A row action's tooltip is its own label, so the words are Filament's and are never written twice.
        $label = static fn (Action $action): string|Htmlable|null => $action->getLabel();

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
                // What the role holds of what the editor offers on its guard, as the View page counts it. One count in the list's
                // own query, under the name it always had, so the column sorts by it and a copy leaves it out (RoleActions::duplicate()).
                ViewColumn::make('permissions_count')
                    ->label(__('fin-protector::roles.table.permissions'))
                    ->view('fin-protector::tables.columns.share')
                    ->counts(['permissions' => static fn (Builder $query): Builder => self::offeredOnly($query, $offeredOn())])
                    ->viewData(static fn (Model $record, mixed $state): array => [
                        // The super admin role has every permission, whatever rows it holds. The column still sorts by the rows.
                        'every' => SuperAdmin::isRole($record),
                        'held' => (int) $state,
                        // The keys the editor offers on the role's guard, as its View page counts them: on a guard no panel uses, the config's general custom keys.
                        'total' => count($offeredOn()[(string) $record->getAttribute('guard_name')] ?? []),
                    ])
                    ->sortable(),
                TextColumn::make('users_count')
                    ->label(__('fin-protector::roles.table.users'))
                    ->badge()
                    ->color('gray')
                    ->icon(Heroicon::User)
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label(__('fin-protector::roles.table.updated_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            // Icon buttons here only: Duplicate and Delete are the View and Edit pages' header actions too, and keep their buttons there.
            ->recordActions([
                ViewAction::make()->iconButton()->tooltip($label),
                EditAction::make()->iconButton()->tooltip($label),
                RoleActions::duplicate()->iconButton()->tooltip($label),
                RoleActions::delete()->iconButton()->tooltip($label)->after(static function () use (&$guards): void {
                    $guards = null;
                }),
            ]);
    }

    /**
     * Narrows a role's permissions to the rows the editor offers: a row on
     * the role's own guard whose name that guard offers. A guard that offers
     * nothing is left out, and with nothing offered on any guard nothing is
     * left.
     *
     * @param  array<string, list<string>>  $offered  the offered names by guard
     */
    private static function offeredOnly(Builder $query, array $offered): Builder
    {
        $offered = array_filter($offered);

        if ($offered === []) {
            return $query->whereRaw('1 = 0');
        }

        $model = FinProtectorPlugin::roleResourceClass()::getModel();

        return $query
            // A role can hold a row of another guard, as an app that changed guards leaves them. It is not counted, as the View page does not count it.
            ->whereColumn($query->qualifyColumn('guard_name'), (new $model)->qualifyColumn('guard_name'))
            ->where(static function (Builder $query) use ($offered): void {
                foreach ($offered as $guard => $names) {
                    $query->orWhere(static fn (Builder $query): Builder => $query->where($query->qualifyColumn('guard_name'), $guard)->whereIn($query->qualifyColumn('name'), $names));
                }
            });
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles\Schemas;

use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Forms\Components\PermissionsField;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

final class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                self::name(static fn (Get $get, ?Model $record): string => self::guardFor($get, $record), ignoreRecord: true),
                Select::make('guard_name')
                    ->label(__('fin-protector::roles.form.guard'))
                    ->options(static fn (): array => array_combine(self::guards(), self::guards()))
                    ->default(static fn (): string => Filament::getAuthGuard())
                    ->required()
                    ->selectablePlaceholder(false)
                    ->live()
                    ->visible(static fn (string $operation): bool => self::choosesGuard($operation))
                    // A tick the chosen guard is not offered is dropped, so the admin is not sent back by the field's own rule.
                    // The guard is the one the role is saved with, so a value a request puts into the hidden field drops nothing.
                    ->afterStateUpdated(static function (Set $set, Get $get, ?Model $record): void {
                        $ticked = $get('permissions');

                        $set('permissions', array_values(array_intersect(is_array($ticked) ? $ticked : [], app(PermissionTree::class)->offered(self::guardFor($get, $record)))));
                    }),
                // Where nobody chooses the guard, it is shown: the role's own, or the one a new role gets. An entry, so the form sends nothing for it.
                TextEntry::make('guard')
                    ->label(__('fin-protector::roles.form.guard'))
                    ->state(static fn (Get $get, ?Model $record): string => $record !== null && $record->exists ? (string) $record->getAttribute('guard_name') : self::guardFor($get, $record))
                    ->helperText(__('fin-protector::roles.form.guard_fixed'))
                    ->hidden(static fn (string $operation): bool => self::choosesGuard($operation)),
            ]),
            PermissionsField::make('permissions')
                ->label(__('fin-protector::roles.table.permissions'))
                ->guard(static fn (Get $get, ?Model $record): string => self::guardFor($get, $record)),
        ]);
    }

    /**
     * Whether the form offers a choice of guard: only for a new role, and
     * only where the app's panels use more than one.
     */
    public static function choosesGuard(string $operation): bool
    {
        return $operation === 'create' && count(self::guards()) > 1;
    }

    /**
     * The name of a role: required, 255 characters at most, free on the
     * guard the closure answers, and not the super admin role's unless a
     * super admin is signed in. The form ignores the role being edited. The
     * dialog of a copy does not, since the source's own name is taken.
     */
    public static function name(Closure $guard, bool $ignoreRecord): TextInput
    {
        return TextInput::make('name')
            ->label(__('fin-protector::roles.form.name'))
            ->required()
            ->maxLength(255)
            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                if (SuperAdmin::isName($value) && ! SuperAdmin::isSignedIn()) {
                    $fail(__('fin-protector::roles.super_admin.name'));
                }
            })
            // On the role model's whole table, by name and guard, as the database's own index is.
            // Not through the resource's query: a list a host narrowed would pass a name the index then refuses.
            ->unique(
                table: static fn (): string => app(PermissionRegistrar::class)->getRoleClass(),
                ignoreRecord: $ignoreRecord,
                modifyRuleUsing: static fn (Unique $rule, TextInput $component): Unique => $rule->where('guard_name', (string) $component->evaluate($guard)),
            );
    }

    /**
     * Refuses a role that somebody who is no super admin has just stored
     * under the super admin role's name. A page or a role model of the
     * host's can change the name after the form was checked, and a number a
     * request sends for a name is stored as a text, so the row is read again
     * and neither the form nor the model in hand is asked. Call it after the
     * save and inside its transaction, which then takes the row back.
     *
     * @param  string  $key  the field that shows the error
     *
     * @throws ValidationException
     */
    public static function assertNameIsFree(Model $role, string $key): void
    {
        if (SuperAdmin::role() === null || SuperAdmin::isSignedIn()) {
            return;
        }

        if (SuperAdmin::isRole($role->fresh() ?? $role)) {
            throw ValidationException::withMessages([$key => __('fin-protector::roles.super_admin.name')]);
        }
    }

    /**
     * The guards of the app's panels, in the order the panels are registered.
     *
     * @return list<string>
     */
    public static function guards(): array
    {
        $guards = [];

        foreach (Filament::getPanels() as $panel) {
            $guards[$panel->getAuthGuard()] = true;
        }

        return array_map(strval(...), array_keys($guards));
    }

    /**
     * The guard the role is saved with, so the guard a name has to be free
     * on and the one the permission field draws for: the role's own, or the
     * one chosen for a new role, or this panel's while the form has no guard
     * field. A guard a request puts into the hidden field is not read.
     */
    private static function guardFor(Get $get, ?Model $record): string
    {
        return self::guardOf($record) ?? (string) ((count(self::guards()) > 1 ? $get('guard_name') : null) ?? Filament::getAuthGuard());
    }

    /**
     * The guard of a role that exists. It never changes on this screen.
     */
    private static function guardOf(?Model $record): ?string
    {
        $guard = $record !== null && $record->exists ? $record->getAttribute('guard_name') : null;

        return is_string($guard) && $guard !== '' ? $guard : null;
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Editor;

use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use FinityLabs\FinProtector\Forms\Components\PermissionsField;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\CreateRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\ListRoleForms;
use Spatie\Permission\PermissionRegistrar;

/**
 * A role form for the tests and nothing else: a name and the permission
 * field, on the role model spatie is configured with.
 */
class RoleFormResource extends Resource
{
    protected static ?string $slug = 'role-forms';

    /** @var (callable(PermissionsField): PermissionsField)|null what one test wants changed on the field */
    public static $configureField = null;

    public static function getModel(): string
    {
        return app(PermissionRegistrar::class)->getRoleClass();
    }

    public static function form(Schema $schema): Schema
    {
        $field = PermissionsField::make('permissions');

        return $schema->columns(1)->components([
            TextInput::make('name')->required()->maxLength(20),
            static::$configureField ? (static::$configureField)($field) : $field,
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoleForms::route('/'),
            'create' => CreateRoleForm::route('/create'),
            'edit' => EditRoleForm::route('/{record}/edit'),
        ];
    }
}

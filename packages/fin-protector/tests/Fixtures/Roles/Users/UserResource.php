<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Roles\Users;

use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use FinityLabs\FinProtector\Forms\Components\RolesSelect;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages\CreateUser;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages\EditUser;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\Users\Pages\ListUsers;
use FinityLabs\FinProtector\Tests\Fixtures\User;

/**
 * A host's own user form with the role select in it, as the README will
 * show it: one line, nothing configured.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'users';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->required(),
            TextInput::make('email')->required(),
            RolesSelect::make('roles'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}

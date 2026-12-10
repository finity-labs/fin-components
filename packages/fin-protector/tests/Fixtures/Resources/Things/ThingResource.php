<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resources\Things;

use Filament\Resources\Resource;
use Filament\Resources\ResourceConfiguration;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\Pages\ListThings;

class ThingResource extends Resource
{
    protected static ?string $model = Thing::class;

    protected static ?string $configurationClass = ResourceConfiguration::class;

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListThings::route('/')];
    }
}

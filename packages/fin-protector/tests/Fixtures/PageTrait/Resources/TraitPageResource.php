<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * A resource without the trait, whose page has it.
 */
class TraitPageResource extends Resource
{
    protected static ?string $model = Thing::class;

    protected static ?string $slug = 'trait-page-things';

    public static function getPages(): array
    {
        return ['index' => ListWithTrait::route('/')];
    }
}

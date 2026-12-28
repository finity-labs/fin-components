<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * The trait on a resource.
 */
class TraitResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = Thing::class;

    protected static ?string $slug = 'trait-things';

    public static function getPages(): array
    {
        return ['index' => ListTraitThings::route('/')];
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Resources;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * A resource whose page has the trait and does not ask it.
 */
class ForgetsResource extends Resource
{
    protected static ?string $model = Thing::class;

    protected static ?string $slug = 'forgets-things';

    public static function getPages(): array
    {
        return ['index' => ListForgets::route('/')];
    }
}

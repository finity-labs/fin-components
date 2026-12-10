<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Models\Media;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\Pages\ListMedia;

/**
 * Stands in for a vendor resource: no declaration, and the host changes it
 * from the config.
 */
class MediaResource extends Resource
{
    protected static ?string $model = Media::class;

    public static function getPages(): array
    {
        return ['index' => ListMedia::route('/')];
    }
}

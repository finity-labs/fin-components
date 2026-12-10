<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\ListPosts;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\PostAnalytics;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;

/**
 * On both panels. Declares through the attribute, over a model that uses
 * SoftDeletes.
 */
#[Permissions(add: ['publish' => 'Publish post'], except: ['deleteAny'], group: 'Blog')]
class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'analytics' => PostAnalytics::route('/analytics'),
        ];
    }

    public static function getWidgets(): array
    {
        return [PostStats::class];
    }
}

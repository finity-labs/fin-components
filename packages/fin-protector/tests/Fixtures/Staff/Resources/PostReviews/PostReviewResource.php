<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\Pages\ListPostReviews;

/**
 * A second resource on the Post model, found by discoverResources().
 * Declares through methods only.
 */
class PostReviewResource extends Resource
{
    protected static ?string $model = Post::class;

    /** @return list<string> */
    public static function getPermissionOnly(): array
    {
        return ['viewAny', 'view'];
    }

    /** @return array<string, string> */
    public static function getPermissionAdd(): array
    {
        return ['approve' => 'Approve post'];
    }

    public static function getPages(): array
    {
        return ['index' => ListPostReviews::route('/')];
    }
}

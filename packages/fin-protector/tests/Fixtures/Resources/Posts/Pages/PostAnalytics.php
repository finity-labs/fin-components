<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages;

use Filament\Resources\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;

/**
 * A resource's own custom page. The declaration on it is misplaced on
 * purpose.
 */
#[Permissions(label: 'Post analytics')]
class PostAnalytics extends Page
{
    protected static string $resource = PostResource::class;
}

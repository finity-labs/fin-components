<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\Pages;

use Filament\Resources\Pages\ListRecords;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;

class ListPostReviews extends ListRecords
{
    protected static string $resource = PostReviewResource::class;
}

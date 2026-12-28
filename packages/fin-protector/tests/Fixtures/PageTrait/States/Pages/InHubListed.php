<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * In the closed cluster and listed, and nothing asks.
 */
#[Permissions]
class InHubListed extends Page
{
    protected static ?string $cluster = Hub::class;
}

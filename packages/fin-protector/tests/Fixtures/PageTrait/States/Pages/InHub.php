<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;

/**
 * In the closed cluster, not listed, and nothing asks.
 */
class InHub extends Page
{
    protected static ?string $cluster = Hub::class;
}

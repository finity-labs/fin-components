<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;

/**
 * In the closed cluster, not listed, with a rule of its own.
 */
class InHubRule extends Page
{
    protected static ?string $cluster = Hub::class;

    public static function canAccess(): bool
    {
        return auth()->id() === 1;
    }
}

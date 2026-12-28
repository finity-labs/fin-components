<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use Filament\Pages\Page;

/**
 * In a cluster that is open itself.
 */
class InOpenHub extends Page
{
    protected static ?string $cluster = OpenHub::class;
}

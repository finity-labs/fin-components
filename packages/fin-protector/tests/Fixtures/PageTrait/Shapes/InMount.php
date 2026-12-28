<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;

/**
 * A known limit: the check stands in mount().
 */
class InMount extends Page
{
    public function mount(): void
    {
        abort_unless(auth()->id() === 1, 403);
    }
}

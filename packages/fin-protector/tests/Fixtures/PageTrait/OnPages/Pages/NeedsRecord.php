<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Pages;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets\Totals;
use Illuminate\Database\Eloquent\Model;

/**
 * Its header needs what only an opened page has. Its footer needs nothing.
 */
class NeedsRecord extends Page
{
    use RequiresPermission;

    public Model $record;

    protected function getHeaderWidgets(): array
    {
        return $this->record->exists ? [Totals::class] : [];
    }

    protected function getFooterWidgets(): array
    {
        return [Totals::class];
    }
}

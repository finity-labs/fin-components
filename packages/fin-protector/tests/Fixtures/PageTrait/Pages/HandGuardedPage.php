<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Page;

/**
 * The same, where the view asks canView() first.
 */
class HandGuardedPage extends Page
{
    protected string $view = 'page-trait::by-hand-guarded';
}

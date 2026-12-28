<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Page;

/**
 * A page whose view names a closed widget by hand.
 */
class HandPage extends Page
{
    protected string $view = 'page-trait::by-hand';
}

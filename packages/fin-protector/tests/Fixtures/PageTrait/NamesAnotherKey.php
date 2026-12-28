<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Registry\KeyResolver;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports\SalesReport;

/**
 * Its description names the permission of another page, so that page is read
 * while this one is.
 */
class NamesAnotherKey extends Page
{
    public static function getPermissionDescription(): string
    {
        return 'Belongs to '.app(KeyResolver::class)->key(SalesReport::class);
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * Its description names the permission of another page, so that page is read
 * while this one is.
 */
class Payroll extends Page
{
    use RequiresPermission;

    public static function getPermissionDescription(): string
    {
        return 'Belongs to '.SalesReport::permissionKey();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Text::make('payroll-drawn')]);
    }
}

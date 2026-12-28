<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait on the page a tenant is registered on.
 */
class ClosedTenantRegistration extends RegisterTenant
{
    use RequiresPermission;

    public static function getLabel(): string
    {
        return 'Register';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }
}

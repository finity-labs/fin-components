<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Schema;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait on a tenant's profile page, where Filament asks canView() with
 * the tenant as well.
 */
class ClosedTenantProfile extends EditTenantProfile
{
    use RequiresPermission;

    public static function getLabel(): string
    {
        return 'Profile';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }
}

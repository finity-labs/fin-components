<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Auth\Pages\EditProfile;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait on a panel's profile page. No panel lists such a page.
 */
class ClosedProfile extends EditProfile
{
    use RequiresPermission;
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Auth\Pages\Login;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait on the page people sign in on.
 */
class ClosedLogin extends Login
{
    use RequiresPermission;
}

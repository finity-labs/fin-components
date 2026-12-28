<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Auth\Pages\Register;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * The trait on the page people register on.
 */
class ClosedRegistration extends Register
{
    use RequiresPermission;
}

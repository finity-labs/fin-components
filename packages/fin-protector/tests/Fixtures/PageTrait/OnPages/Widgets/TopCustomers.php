<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Listed, and nothing asks for it: two abilities and a text of its own.
 */
#[Permissions(add: ['refresh' => 'Refresh'], description: 'The ten that bought most')]
class TopCustomers extends Widget {}

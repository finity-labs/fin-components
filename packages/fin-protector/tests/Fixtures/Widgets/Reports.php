<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * A widget with the same short name as the page Reports, so both build the
 * key reports.view.
 */
#[Permissions]
class Reports extends Widget {}

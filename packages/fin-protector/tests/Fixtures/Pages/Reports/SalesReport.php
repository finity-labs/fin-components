<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * A page in a sub-folder.
 */
#[Permissions]
class SalesReport extends Page {}

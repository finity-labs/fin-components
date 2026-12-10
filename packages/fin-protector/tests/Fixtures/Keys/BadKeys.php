<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Keys;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Entries under keys that are not ability => key, next to one that is.
 */
#[Permissions(keys: ['view-audit-log', 'view' => 7, 'save' => '', 'export' => 'audit.export'], add: ['export'])]
class BadKeys extends Page {}

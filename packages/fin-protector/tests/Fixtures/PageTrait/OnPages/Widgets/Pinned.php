<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Pinned to one key by hand, on a dashboard of the app's own.
 */
#[Permissions(key: 'board-notes', label: 'Notes')]
class Pinned extends Widget {}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Widgets;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Listed, and nothing asks for its permission.
 */
#[Permissions]
class ListedStats extends Widget {}

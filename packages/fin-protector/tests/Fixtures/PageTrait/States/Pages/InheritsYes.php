<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;

use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes\SaysYes;

/**
 * Listed, and its parent's method lets everybody in.
 */
#[Permissions]
class InheritsYes extends SaysYes {}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * The attribute with no arguments. That alone is a declaration.
 */
#[Permissions]
final class BareAttribute {}

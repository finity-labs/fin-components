<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * Its own attribute replaces the parent's whole.
 */
#[Permissions(group: 'Own')]
class ReplacesDeclaration extends ByAttribute {}

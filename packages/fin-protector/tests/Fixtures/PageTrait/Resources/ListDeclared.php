<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources;

use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * The trait on a resource's own page, and a declaration beside it. The
 * declaration is misplaced on purpose.
 */
#[Permissions(label: 'Things')]
class ListDeclared extends ListWithTrait {}

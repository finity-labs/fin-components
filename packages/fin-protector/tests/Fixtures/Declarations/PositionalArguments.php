<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * The first four arguments by position, the last by name. The add list mixes
 * an ability with no label and one with a label.
 */
#[Permissions(['publish', 'export' => 'Export posts'], ['viewAny', 'view', 'update'], ['update'], 'Blog', key: 'post')]
final class PositionalArguments {}

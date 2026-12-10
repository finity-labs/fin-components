<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Policies;

use RuntimeException;

/**
 * A policy whose constructor throws, so asking the gate for it fails.
 */
class UnbuildablePolicy
{
    public function __construct()
    {
        throw new RuntimeException('policy cannot be built');
    }
}

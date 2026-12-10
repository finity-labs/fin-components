<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use RuntimeException;

/**
 * A class of none of the four contracts. Its constructor throws, so a test
 * sees whether anything built it.
 */
final class FitsNoContract
{
    public function __construct()
    {
        throw new RuntimeException('a class of no contract was built');
    }
}

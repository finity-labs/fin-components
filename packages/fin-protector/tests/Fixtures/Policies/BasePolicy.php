<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Policies;

use FinityLabs\FinProtector\Tests\Fixtures\User;

/**
 * Holds the method the policy below inherits.
 */
abstract class BasePolicy
{
    public function before(User $user): ?bool
    {
        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can('post.viewAny');
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Policies;

use FinityLabs\FinProtector\Tests\Fixtures\User;

/**
 * Every method names its key. The name is one Laravel does not guess from
 * the model's, so a test that wants this policy registers it.
 */
class NamesEveryOrderKey
{
    public function viewAny(User $user): bool
    {
        return $user->can('order.viewAny');
    }

    public function view(User $user): bool
    {
        return $user->can('order.view');
    }

    public function create(User $user): bool
    {
        return $user->can('order.create');
    }

    public function update(User $user): bool
    {
        return $user->can('order.update');
    }

    public function delete(User $user): bool
    {
        return $user->can('order.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('order.deleteAny');
    }
}

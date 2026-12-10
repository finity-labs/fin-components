<?php

declare(strict_types=1);

namespace Acme\Audit\Policies;

/**
 * A package's policy that names the keys its model gets, and has no method
 * for deleteAny.
 */
class EntryPolicy
{
    public function viewAny(object $user): bool
    {
        return $user->can('audit.entry.viewAny');
    }

    public function view(object $user): bool
    {
        return $user->can('audit.entry.view');
    }

    public function create(object $user): bool
    {
        return $user->can('audit.entry.create');
    }

    public function update(object $user): bool
    {
        return $user->can('audit.entry.update');
    }

    public function delete(object $user): bool
    {
        return $user->can('audit.entry.delete');
    }
}

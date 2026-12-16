<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Policies;

use Filament\Exceptions\NoDefaultPanelSetException;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;

/**
 * The policy the plugin puts on the role model when the host asks for it.
 * Each method is one check of the roles screen's own permission for that
 * ability, under the key the editor offers for it.
 */
class RolePolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $this->holds($user, 'viewAny');
    }

    public function view(Authorizable $user, Model $role): bool
    {
        return $this->holds($user, 'view');
    }

    public function create(Authorizable $user): bool
    {
        return $this->holds($user, 'create');
    }

    public function update(Authorizable $user, Model $role): bool
    {
        return $this->holds($user, 'update');
    }

    public function delete(Authorizable $user, Model $role): bool
    {
        return $this->holds($user, 'delete');
    }

    public function replicate(Authorizable $user, Model $role): bool
    {
        return $this->holds($user, 'replicate');
    }

    /**
     * Asks the class in force on the current or default panel for its keys.
     * A check outside a panel request, in an app with no panel marked
     * default, has no panel to ask, and asks the package's own class.
     */
    protected function holds(Authorizable $user, string $ability): bool
    {
        try {
            $resource = FinProtectorPlugin::roleResourceClass();
        } catch (NoDefaultPanelSetException) {
            $resource = RoleResource::class;
        }

        $key = $resource::permissionKeys()[$ability] ?? null;

        return $key !== null && $user->can($key);
    }
}

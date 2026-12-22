<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles;

use Filament\Actions\ReplicateAction;
use FinityLabs\FinProtector\FinProtectorPlugin;
use Illuminate\Database\ConnectionInterface;
use Spatie\Permission\PermissionRegistrar;

/**
 * Filament's Replicate action with its transaction on the connection the
 * role model is on. Filament opens an action's transaction on the app's
 * default connection, so a copy saved on another connection would stay when
 * its permissions could not be copied. A copy and what it takes over are
 * written together or not at all: these three always run, as the pages' own
 * do, and after a rollback they drop what spatie cached while the failed
 * copy was still open.
 */
final class ReplicateRoleAction extends ReplicateAction
{
    public function beginDatabaseTransaction(): void
    {
        $this->roleConnection()->beginTransaction();
    }

    public function commitDatabaseTransaction(): void
    {
        $this->roleConnection()->commit();
    }

    public function rollBackDatabaseTransaction(): void
    {
        $this->roleConnection()->rollBack();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function roleConnection(): ConnectionInterface
    {
        return FinProtectorPlugin::roleResourceClass()::getModel()::query()->getConnection();
    }
}

<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles\Pages\Concerns;

use Illuminate\Database\ConnectionInterface;
use Spatie\Permission\PermissionRegistrar;

/**
 * A role's own columns and its permissions are written together or not at
 * all, whatever the panel's setting. Filament's three methods do nothing
 * while the page's own setting, or the panel's where the page has none, has
 * transactions off, and open theirs on the app's default connection. These
 * always run, on the connection the role model is on, and after a rollback
 * they drop what spatie cached while the failed save was still open.
 */
trait SavesInOneTransaction
{
    protected function beginDatabaseTransaction(): void
    {
        $this->roleConnection()->beginTransaction();
    }

    protected function commitDatabaseTransaction(): void
    {
        $this->roleConnection()->commit();
    }

    protected function rollBackDatabaseTransaction(): void
    {
        $this->roleConnection()->rollBack();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function roleConnection(): ConnectionInterface
    {
        return static::getResource()::getModel()::query()->getConnection();
    }
}

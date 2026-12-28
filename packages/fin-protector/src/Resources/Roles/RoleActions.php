<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Resources\Roles;

use Filament\Actions\DeleteAction;
use Filament\Actions\ReplicateAction;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Resources\Roles\Schemas\RoleForm;
use FinityLabs\FinProtector\Roles\RolePermissionWriter;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * The two actions the list, the view page and the edit page share. Both are
 * Filament's own, Replicate with its transaction moved to the role model's
 * connection, and neither has a check of its own: the page asks the resource
 * for delete and for replicate, and the resource's one rule answers.
 */
final class RoleActions
{
    public static function delete(): DeleteAction
    {
        return DeleteAction::make()
            ->modalDescription(static function (Model $record): string {
                $count = FinProtectorPlugin::roleResourceClass()::holderCount($record);

                // The sentence for nobody has a line of its own: a language with three plural forms cannot write it as one case of the other.
                return $count === 0
                    ? (string) __('fin-protector::roles.delete.nobody')
                    : trans_choice('fin-protector::roles.delete.description', $count, ['count' => $count]);
            })
            ->using(static fn (Model $record): bool => self::deleteWhole($record));
    }

    /**
     * Deletes a role with every row that points at it, or nothing: one
     * transaction, rolled back when anything refuses the deletion, because
     * spatie's own hook has taken the role's permissions off by then.
     *
     * That hook also asks the role's guard for its user model. A guard the
     * app no longer has gives none, and one whose provider names a class
     * that is gone gives a name nothing can load: the hook throws, and the
     * role would stay with nothing left of what it held. Such a role goes by
     * its tables and with no model event, spatie's hook being one. A role
     * model that soft-deletes never gets that far in the hook, and is
     * deleted as the model says.
     */
    private static function deleteWhole(Model $role): bool
    {
        $connection = $role->getConnection();
        $connection->beginTransaction();

        try {
            $softDeletes = method_exists($role, 'isForceDeleting') && ! $role->isForceDeleting();
            $guard = (string) ($role->getAttribute('guard_name') ?? config('auth.defaults.guard'));

            $holder = getModelForGuard($guard);

            if ($softDeletes || ($holder !== null && class_exists($holder))) {
                $deleted = (bool) $role->delete();
            } else {
                foreach (['model_has_roles', 'role_has_permissions'] as $table) {
                    $connection->table((string) config('permission.table_names.'.$table))->where(app(PermissionRegistrar::class)->pivotRole, $role->getKey())->delete();
                }

                $deleted = (bool) $role::withoutEvents(static fn (): ?bool => $role->delete());
            }
        } catch (Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }

        if (! $deleted) {
            $connection->rollBack();

            return false;
        }

        // After the commit: before it, another request could cache the role once more.
        $connection->afterCommit(static fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());
        $connection->commit();

        return true;
    }

    public static function duplicate(): ReplicateAction
    {
        return ReplicateRoleAction::make()
            // The dialog starts empty: the source's own name can never be the copy's.
            ->mutateRecordDataUsing(static fn (): array => ['name' => null])
            // The action hands its record over. A field inside the dialog is not given one.
            ->schema(static fn (Model $record): array => [
                RoleForm::name(static fn (): string => (string) $record->getAttribute('guard_name'), ignoreRecord: false),
            ])
            // A row of the list carries its two counts as attributes, and a copy would try to store them.
            ->excludeAttributes(['users_count', 'permissions_count'])
            // The copy and its permissions are one transaction, on the role model's connection: see the action's class.
            ->databaseTransaction()
            ->after(static function (Model $replica, Model $record, ReplicateAction $action): void {
                // The copy is stored by now and the transaction is still open, so a name that is not free takes it back. The dialog's field has a key of its own.
                RoleForm::assertNameIsFree($replica, 'mountedActions.'.$action->getNestingIndex().'.data.name');

                app(RolePermissionWriter::class)->copy($record, $replica);
            })
            // Duplicate needs replicate and nothing else. Its maker goes to the copy's edit page if they may edit it,
            // else to the list, where the copy is a new row. Every page of the screen asks viewAny, so the list is open to them.
            ->successRedirectUrl(static function (Model $replica): string {
                $resource = FinProtectorPlugin::roleResourceClass();

                return $resource::canEdit($replica)
                    ? $resource::getUrl('edit', ['record' => $replica])
                    : $resource::getUrl('index');
            });
    }
}

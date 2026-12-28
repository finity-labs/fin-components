<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\RowPlan;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use Spatie\Permission\PermissionRegistrar;

/**
 * The super admin role the config names, where it gives nobody anything: it
 * is not there, nobody holds it, or spatie's teams switch it off. At most one
 * of the three, and nothing where no role is named. It sends two selects at
 * the most and changes nothing.
 */
final class SuperAdminReading
{
    private const TEAMS_ARE_ON = 'spatie\'s teams are on, so the super admin role in config/fin-protector.php gives nobody anything';

    private const NAME_NONE = 'set super_admin.role to null, and use spatie\'s own Gate::before recipe';

    private const NO_ROLE = 'the super admin role named in config/fin-protector.php does not exist';

    private const NO_HOLDER = 'nobody holds the super admin role';

    private const MAKE_ONE = 'php artisan fin-protector:super-admin';

    public function __construct(private readonly PermissionRegistrar $registrar) {}

    /**
     * Where the rows of no guard could be read, the tables of the roles are
     * not asked either. That teams are on is known without a table.
     *
     * A role is looked for by its name alone, because the rule does not look
     * at the guard, and through the app's role model as it stands: a role
     * that model hides makes nobody a super admin. Whether a holder is still
     * there is not asked, as the row says that the role was given.
     *
     * @param  list<RowPlan>  $rowPlans
     *
     * @return list<CheckFinding> none or one
     */
    public function findings(array $rowPlans): array
    {
        $name = SuperAdmin::configured();

        if ($name === null) {
            return [];
        }

        if (SuperAdmin::role() === null) {
            return [new CheckFinding(CheckType::SuperAdminWithTeams, $name, self::TEAMS_ARE_ON, self::NAME_NONE)];
        }

        if (array_filter($rowPlans, static fn (RowPlan $plan): bool => $plan->state === RowsState::Ready) === []) {
            return [];
        }

        // The database may take another spelling for the same name, and that role makes nobody a super admin.
        $roles = $this->registrar->getRoleClass()::query()->where('name', $name)->get()->filter(SuperAdmin::isRole(...));
        $role = $roles->first();

        if ($role === null) {
            return [new CheckFinding(CheckType::NoSuperAdminRole, $name, self::NO_ROLE, self::MAKE_ONE)];
        }

        $isHeld = $role->getConnection()
            ->table((string) config('permission.table_names.model_has_roles'))
            ->whereIn($this->registrar->pivotRole, $roles->modelKeys())
            ->exists();

        return $isHeld ? [] : [new CheckFinding(CheckType::NoSuperAdmin, $name, self::NO_HOLDER, self::MAKE_ONE)];
    }
}

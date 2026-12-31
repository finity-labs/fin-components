<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\RowPlan;
use FinityLabs\FinProtector\Registry\KeyResolver;
use FinityLabs\FinProtector\Registry\PanelAccess;
use FinityLabs\FinProtector\Roles\PermissionRows;

/**
 * The rows of the panels' guards beside the keys declared for them: the rows
 * nothing declares, and the keys no role holds. It reads every row of a
 * guard in one statement and changes none.
 */
final class RowReading
{
    public function __construct(
        private readonly PermissionRows $rows,
        private readonly PanelAccess $access,
    ) {}

    /**
     * Per guard whose rows can be read. A row is declared where it is a
     * key's own, where it is stored as another spelling of a key, where its
     * name is a key that is refused a row, and where it is the access key of
     * a panel that is left out under exclude_panels: such a panel still asks
     * for its key, and the editor offers no box for it. A key with no row of
     * its own is not among the unheld ones: that is said elsewhere.
     *
     * @param  list<RowPlan>  $rowPlans
     *
     * @return array<string, array{undeclared: array<string, int>, unheld: list<string>}> undeclared is a row's name => how many roles hold it
     */
    public function of(array $rowPlans): array
    {
        $read = [];

        foreach ($rowPlans as $plan) {
            if ($plan->state !== RowsState::Ready) {
                continue;
            }

            // The driver may give an id as a number in one place and as text in another, and PHP keeps a key made only of digits as a number.
            $keys = [];

            foreach ($plan->own as $key => $id) {
                $keys[(string) $id] = (string) $key;
            }

            $known = array_map('strval', [...array_values($plan->twins), ...array_keys($plan->refused), ...$this->askedByLeftOutPanels($plan->guard)]);
            $undeclared = $unheld = [];

            foreach ($this->rows->all($plan->guard) as $row) {
                $key = $keys[(string) $row['id']] ?? null;

                if ($key === null && ! in_array($row['name'], $known, true)) {
                    $undeclared[$row['name']] = $row['roles'];
                }

                if ($key !== null && $row['roles'] === 0) {
                    $unheld[] = $key;
                }
            }

            $read[$plan->guard] = ['undeclared' => $undeclared, 'unheld' => $unheld];
        }

        return $read;
    }

    /**
     * The access keys of the guard's panels that are left out under
     * exclude_panels and still ask for one.
     *
     * @return list<string>
     */
    private function askedByLeftOutPanels(string $guard): array
    {
        $leftOut = KeyResolver::listOf('exclude_panels');
        $keys = [];

        foreach (Filament::getPanels() as $id => $panel) {
            $key = $this->access->of($panel)['key'];

            if ($key !== null && $panel->getAuthGuard() === $guard && in_array((string) $id, $leftOut, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}

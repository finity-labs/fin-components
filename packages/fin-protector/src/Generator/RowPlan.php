<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\RowsState;

/**
 * The permission rows of one guard, as a run finds them and as it leaves
 * them. A dry run prints the plan and a real run applies it, so the two
 * cannot differ.
 *
 * A plan is made by reading only. What the write did is on the plan the
 * planner hands back after it: until then created and existed are null.
 */
final class RowPlan
{
    /**
     * @param  string|null  $reason  why the rows were not looked at, where the state is that there is no database: the driver's message on one line
     * @param  list<string>  $due  the keys with no row in any spelling: a run creates them
     * @param  array<string, int|string>  $own  key => the id of its own row
     * @param  array<string, string>  $twins  key => the name its row is stored under, in another spelling
     * @param  array<int|string, array{0: string, 1: string|int|null}>  $refused  key => why it gets no row, and the detail: the character, the limit, the other spelling. PHP keeps a key made only of digits as a number here, and an ability whose key came out empty stands under the empty key
     * @param  list<string>|null  $created  after the write: the keys it created
     * @param  list<string>|null  $existed  after the write: the keys another request had created since the plan was made
     * @param  string|null  $failed  after a write that was not made: the reason on one line. No row of the run is left then
     */
    public function __construct(
        public readonly string $guard,
        public readonly RowsState $state = RowsState::Ready,
        public readonly ?string $reason = null,
        public readonly array $due = [],
        public readonly array $own = [],
        public readonly array $twins = [],
        public readonly array $refused = [],
        public readonly ?array $created = null,
        public readonly ?array $existed = null,
        public readonly ?string $failed = null,
    ) {}

    /**
     * A copy of the plan with the named fields changed.
     */
    public function with(mixed ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}

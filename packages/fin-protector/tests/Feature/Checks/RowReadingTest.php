<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\RowReading;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\RowPlan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The rows of a guard beside the keys declared for it: what nothing
 * declares, and what no role holds. The plans are made by hand, so each
 * test says which rows are a key's own.
 */

/**
 * A row, held by as many roles as said. Returns its id.
 */
function finProtectorReadingRow(string $name, string $guard = 'web', int $roles = 0): int
{
    $permission = app(PermissionRegistrar::class)->getPermissionClass()::query()->create(['name' => $name, 'guard_name' => $guard]);

    for ($number = 1; $number <= $roles; $number++) {
        app(PermissionRegistrar::class)->getRoleClass()::query()->create(['name' => "{$name} {$number}", 'guard_name' => $guard])->permissions()->attach($permission->getKey());
    }

    return (int) $permission->getKey();
}

it('gives per guard the rows nothing declares with their roles, and the keys no role holds', function (): void {
    $held = finProtectorReadingRow('post.view', roles: 1);
    $unheld = finProtectorReadingRow('post.update');
    $counter = finProtectorReadingRow('post.view', 'counter');
    finProtectorReadingRow('export-reports', roles: 2);
    finProtectorReadingRow('old-reports');
    finProtectorReadingRow('api-only', 'api', 1);

    expect(app(RowReading::class)->of([
        new RowPlan('web', own: ['post.view' => $held, 'post.update' => $unheld]),
        new RowPlan('counter', own: ['post.view' => $counter]),
    ]))->toBe([
        'web' => ['undeclared' => ['export-reports' => 2, 'old-reports' => 0], 'unheld' => ['post.update']],
        'counter' => ['undeclared' => [], 'unheld' => ['post.view']],
    ]);
});

it('takes neither the stored name of a key in another spelling nor a refused key for a row nothing declares', function (): void {
    finProtectorReadingRow('POST.VIEW');
    finProtectorReadingRow('123');
    finProtectorReadingRow('a|b');

    expect(app(RowReading::class)->of([
        new RowPlan('web', twins: ['post.view' => 'POST.VIEW'], refused: ['123' => ['digits', null], 'a|b' => ['character', '|']]),
    ]))->toBe(['web' => ['undeclared' => [], 'unheld' => []]]);
});

it('compares the ids as text: a plan holds what the driver gave', function (): void {
    $id = finProtectorReadingRow('post.view');

    expect(app(RowReading::class)->of([new RowPlan('web', own: ['post.view' => (string) $id])]))
        ->toBe(['web' => ['undeclared' => [], 'unheld' => ['post.view']]]);
});

it('does not call a key with no row one that no role holds', function (): void {
    expect(app(RowReading::class)->of([new RowPlan('web', due: ['post.view'])]))->toBe(['web' => ['undeclared' => [], 'unheld' => []]]);
});

it('sends one statement per guard whose rows can be read, and leaves the others out', function (): void {
    finProtectorReadingRow('post.view');
    $statements = [];
    DB::listen(static function ($query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    $read = app(RowReading::class)->of([
        new RowPlan('web'),
        new RowPlan('counter'),
        new RowPlan('kiosk', RowsState::NoTables),
        new RowPlan('attic', RowsState::NoDatabase, 'gone'),
    ]);

    expect(array_keys($read))->toBe(['web', 'counter'])
        ->and($statements)->toHaveCount(2)
        ->and($statements)->each->toStartWith('select');
});

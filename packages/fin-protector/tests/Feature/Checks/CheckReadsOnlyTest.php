<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Tests\Fixtures\Checks\EveryFinding;
use Illuminate\Cache\ArrayStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\PermissionRegistrar;

/**
 * That the check reads only, told by what happened in a run on a host that
 * holds every kind of finding: the statements it sent, what the caches hold,
 * whether spatie loaded its permissions, the files, the rows, and the
 * processes. No test here reads the source.
 */

/**
 * The keys a cache store of the suite holds.
 *
 * @return list<string>
 */
function finProtectorCheckReadsCacheKeys(ArrayStore $store): array
{
    return array_map(strval(...), array_keys((new ReflectionProperty($store, 'storage'))->getValue($store)));
}

/**
 * Every row of the tables a check reads or could write to.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function finProtectorCheckReadsRows(): array
{
    $rows = [];

    foreach (['permissions' => ['id'], 'roles' => ['id'], 'role_has_permissions' => ['permission_id', 'role_id']] as $table => $order) {
        $query = DB::table($table);

        foreach ($order as $column) {
            $query->orderBy($column);
        }

        $rows[$table] = array_map(static fn (object $row): array => (array) $row, $query->get()->all());
    }

    return $rows;
}

it('reads only: :dataset', function (array $parameters): void {
    $host = EveryFinding::make();
    $registrar = app(PermissionRegistrar::class);
    $loaded = static fn (): mixed => (new ReflectionProperty($registrar, 'permissions'))->getValue($registrar);
    $stores = [Cache::store()->getStore(), $registrar->getCacheStore()];

    expect($stores[0])->toBeInstanceOf(ArrayStore::class)
        ->and($stores[1])->toBeInstanceOf(ArrayStore::class);

    // One key is there beforehand, so a store that is emptied is seen as well as one that is filled.
    Cache::put('a key of the host', 'kept');
    $registrar->clearPermissionsCollection();

    $cached = static fn (): array => array_map(finProtectorCheckReadsCacheKeys(...), $stores);
    $keysBefore = $cached();
    $hashBefore = $host->tree->hash();
    $rowsBefore = finProtectorCheckReadsRows();

    expect($loaded())->toBeNull()
        ->and($rowsBefore['permissions'])->not->toBe([])
        ->and($rowsBefore['role_has_permissions'])->not->toBe([]);

    Process::fake();
    $statements = [];
    $listening = true;

    DB::listen(static function ($query) use (&$statements, &$listening): void {
        if ($listening) {
            $statements[] = $query->sql;
        }
    });

    [$exit, $lines, $printed] = finProtectorCheck($parameters);
    $listening = false;

    // With --json the numbers of the closing line stand in the object.
    if (isset($parameters['--json'])) {
        $object = json_decode($printed, true, flags: JSON_THROW_ON_ERROR);
        $lines = ["{$object['errors']} errors, {$object['warnings']} warnings, {$object['notes']} notes."];
    }

    // The run did its work: it found what is wrong and read the rows.
    expect($exit)->toBe(1)
        ->and(end($lines))->toBe('7 errors, 6 warnings, 4 notes.')
        ->and($statements)->not->toBe([])
        // The statements.
        ->and(array_values(array_filter($statements, static fn (string $sql): bool => preg_match('/^\s*(select|pragma|show|explain)\b/i', $sql) !== 1)))->toBe([])
        // The caches, and spatie's own copy of the permissions.
        ->and($cached())->toBe($keysBefore)
        ->and($loaded())->toBeNull()
        // The files and the rows.
        ->and($host->tree->hash())->toBe($hashBefore)
        ->and(finProtectorCheckReadsRows())->toBe($rowsBefore);

    // The processes.
    Process::assertNothingRan();
})->with([
    'a plain run' => [[]],
    'with -v' => [['-v' => true]],
    'with --strict' => [['--strict' => true]],
    'with --json' => [['--json' => true]],
]);

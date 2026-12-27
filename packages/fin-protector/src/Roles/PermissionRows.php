<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Roles;

use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * The one place that reads and creates permission rows. It takes no row
 * away and changes none.
 *
 * Whether two names are one row is the database's to say, and nothing here
 * guesses it: a name is asked for as it is, and the row that comes back is
 * the key's own where its stored name is the key, letter for letter, and a
 * row in another spelling where it is not. The model and its connection are
 * the ones spatie is configured with.
 *
 * It checks no key. It is handed keys that can be permission names.
 */
final class PermissionRows
{
    public function __construct(
        private readonly PermissionRegistrar $registrar,
    ) {}

    /**
     * Whether rows can be read and written, and where the database does not
     * answer, what it said, on one line. Nothing is thrown.
     *
     * @return array{0: RowsState, 1: ?string}
     */
    public function state(): array
    {
        try {
            $model = $this->model();

            return [$model->getConnection()->getSchemaBuilder()->hasTable($model->getTable()) ? RowsState::Ready : RowsState::NoTables, null];
        } catch (Throwable $thrown) {
            return [RowsState::NoDatabase, Text::oneLine($thrown->getMessage())];
        }
    }

    /**
     * The rows of the guard that the database takes for the keys, by their
     * stored name. A key has a row of its own where its name is among them.
     *
     * @param  list<string>  $keys
     *
     * @return array<string, Model>
     */
    public function read(array $keys, string $guard): array
    {
        if ($keys === []) {
            return [];
        }

        $stored = [];

        foreach ($this->registrar->getPermissionClass()::query()->where('guard_name', $guard)->whereIn('name', $keys)->get() as $row) {
            $stored[(string) $row->getAttribute('name')] = $row;
        }

        return $stored;
    }

    /**
     * The row the database takes for this name on this guard, whatever its
     * spelling, or null. The caller compares the stored name with the key.
     *
     * With $locking the read waits for a row another request is writing and
     * sees one committed a moment ago: a plain read inside a transaction
     * that reads from a snapshot, as on MySQL, does not.
     */
    public function sameRow(string $key, string $guard, bool $locking = false): ?Model
    {
        $query = $this->registrar->getPermissionClass()::query()->where('guard_name', $guard)->where('name', $key);

        return ($locking ? $query->sharedLock() : $query)->first();
    }

    /**
     * What a run would find, read and not written: the keys that have a row
     * of their own, with its id, the keys with no row in any spelling, and
     * the keys whose row is stored in another spelling, with that name.
     *
     * Two keys that are one name for the database and have no row yet are
     * both due here. Only the write can tell that.
     *
     * @param  list<string>  $keys
     *
     * @return array{own: array<string, int|string>, due: list<string>, twins: array<string, string>}
     */
    public function look(array $keys, string $guard): array
    {
        $stored = $this->read($keys, $guard);
        $found = ['own' => [], 'due' => [], 'twins' => []];
        $open = [];

        foreach ($keys as $key) {
            if (isset($stored[$key])) {
                $found['own'][$key] = $stored[$key]->getKey();
            } else {
                $open[$key] = $key;
            }
        }

        $open = array_values($open);

        if ($open === []) {
            return $found;
        }

        // A row that is no key's own spelling answers for one of the open keys. Where every row is some key's own, an open key can still be that key's twin, so the open keys are read once more by themselves. No row at all, or none for them: nothing is stored in another spelling.
        $twins = count($stored) > count($found['own']) || ($stored !== [] && $this->read($open, $guard) !== []);

        foreach ($open as $key) {
            $row = $twins ? $this->sameRow($key, $guard) : null;
            $name = $row === null ? null : (string) $row->getAttribute('name');

            if ($row === null) {
                $found['due'][] = $key;
            } elseif ($name === $key) {
                // Created since the first read.
                $found['own'][$key] = $row->getKey();
            } else {
                $found['twins'][$key] = $name;
            }
        }

        return $found;
    }

    /**
     * Every row of the guard, by the order of their ids: its id, its name as
     * it is stored, and how many roles hold it, the roles of every team
     * among them. One statement, whatever the number of rows.
     *
     * The rows are asked of the database and not of spatie's cached
     * permissions: reading those fills the cache.
     *
     * @return list<array{id: int|string, name: string, roles: int}>
     */
    public function all(string $guard): array
    {
        $rows = [];

        foreach ($this->registrar->getPermissionClass()::query()->where('guard_name', $guard)->withCount('roles')->orderBy($this->model()->getKeyName())->get() as $row) {
            $rows[] = [
                'id' => $row->getKey(),
                'name' => (string) $row->getAttribute('name'),
                'roles' => (int) $row->getAttribute('roles_count'),
            ];
        }

        return $rows;
    }

    /**
     * The row that answers for each key, created on the guard where the
     * database has none. It runs inside the caller's transaction and resets
     * no cache: both are the caller's.
     *
     * "rows" has every key, in the order given, with its own row or with the
     * row in another spelling that the database takes for it. "created" and
     * "existed" name the keys that have a row of their own now, "twins" the
     * others, each with the stored name. A key handed over twice is looked
     * at once.
     *
     * An insert the database refuses for a name it has no row for is thrown
     * on, as the database threw it.
     *
     * @param  list<string>  $keys
     *
     * @return array{rows: array<string, Model>, created: list<string>, existed: list<string>, twins: array<string, string>}
     */
    public function ensure(array $keys, string $guard): array
    {
        $found = ['rows' => [], 'created' => [], 'existed' => [], 'twins' => []];

        if ($keys === []) {
            return $found;
        }

        $permissionClass = $this->registrar->getPermissionClass();
        $connection = $this->model()->getConnection();
        // Matched by exact name: spatie's own lookup compares loosely, so "1e1" would find a row named "10".
        $stored = $this->read($keys, $guard);

        foreach ($keys as $key) {
            if (isset($found['rows'][$key])) {
                continue;
            }

            if (isset($stored[$key])) {
                $found['rows'][$key] = $stored[$key];
                $found['existed'][] = $key;

                continue;
            }

            try {
                // A savepoint of its own, so a refused insert does not spoil the transaction around it.
                $found['rows'][$key] = $connection->transaction(fn (): Model => $permissionClass::query()->create(['name' => $key, 'guard_name' => $guard]));
                $found['created'][] = $key;
            } catch (UniqueConstraintViolationException $refused) {
                // A row is there after all: the database takes another spelling for this name, or another request created the row a moment ago.
                $row = $this->sameRow($key, $guard, locking: true) ?? throw $refused;
                $name = (string) $row->getAttribute('name');
                $found['rows'][$key] = $row;

                if ($name === $key) {
                    $found['existed'][] = $key;
                } else {
                    $found['twins'][$key] = $name;
                }
            }
        }

        return $found;
    }

    /**
     * The rows of every guard, in one transaction on the permission model's
     * connection: a failure on any key leaves no row of the call. spatie's
     * cache is reset once, after the commit, also where the caller opened a
     * transaction of its own around this one.
     *
     * @param  array<string, list<string>>  $byGuard  guard => keys
     *
     * @return array<string, array{created: list<string>, existed: list<string>, twins: array<string, string>}>
     */
    public function create(array $byGuard): array
    {
        $connection = $this->model()->getConnection();

        $done = $connection->transaction(function () use ($byGuard): array {
            $done = [];

            foreach ($byGuard as $guard => $keys) {
                $found = $this->ensure($keys, (string) $guard);

                $done[(string) $guard] = ['created' => $found['created'], 'existed' => $found['existed'], 'twins' => $found['twins']];
            }

            return $done;
        });

        $connection->afterCommit(fn () => $this->registrar->forgetCachedPermissions());

        return $done;
    }

    /**
     * An instance of the permission model spatie is configured with, for
     * its connection and its table.
     */
    private function model(): Model
    {
        return new ($this->registrar->getPermissionClass());
    }
}

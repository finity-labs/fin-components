<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Commands;

use Filament\Facades\Filament;
use Filament\Panel;
use FinityLabs\FinProtector\Commands\Concerns\WritesLines;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Resources\Roles\Schemas\RoleForm;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use Illuminate\Console\Command;
use Illuminate\Console\Prohibitable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;

use function Laravel\Prompts\search;

use Spatie\Permission\Guard;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;
use Throwable;

/**
 * Gives one user the super admin role the config names, takes it away, or
 * lists who holds it. It writes to the table of roles, where the role is
 * missing, and to the one that says who holds which. No permission row is
 * made, changed or taken away. In an app with no user, Filament's own
 * command makes the first one before that.
 *
 * It never picks a user by itself: without --user it asks, and where nobody
 * can answer it stops. Production is no exception and asks for nothing more.
 * An app that does not want the command there switches it off with
 * prohibit().
 *
 * It ends with 0 where it is as was asked for, whether or not anything had to
 * change, with 2 where it cannot do that, and with 1 where the app switched
 * the command off.
 */
class SuperAdminCommand extends Command
{
    use Prohibitable;
    use WritesLines;

    private const MAKE_ONE = 'To make one: php artisan fin-protector:super-admin';

    protected $signature = 'fin-protector:super-admin
        {--user= : The user, by id or email address}
        {--panel= : The panel whose users are meant, where the panels use more than one guard}
        {--revoke : Take the role away}
        {--list : List everyone who holds the role}';

    protected $description = 'Give a user the super admin role, take it away, or list who holds it';

    public function handle(): int
    {
        if ($this->isProhibited()) {
            return self::FAILURE;
        }

        $this->newLine();

        $this->apart = true;

        $name = SuperAdmin::configured();

        if ($name === null) {
            return $this->stop(
                'No super admin role is named.',
                'Set this in config/fin-protector.php:',
                '',
                "    'super_admin' => ['role' => 'super_admin'],",
                '',
                'Everyone who holds that role is a super admin from then on.',
                // The layout is what asks Laravel whether the config is cached, and it holds a list of providers only there.
                ...(app(HostLayout::class)->cachedProviders === null ? [] : ['The config is cached: run php artisan config:cache after the change.']),
            );
        }

        if (SuperAdmin::role() === null) {
            return $this->stop("spatie's teams are on, so nobody is a super admin, whatever config/fin-protector.php names.");
        }

        if ($this->option('list')) {
            return $this->option('user') === null && $this->option('panel') === null && ! $this->option('revoke')
                ? $this->list($name)
                : $this->stop('--list shows everyone who holds the role and takes no other option.');
        }

        $panel = $this->panel();

        if (is_string($panel)) {
            return $this->stop($panel);
        }

        $guard = $panel->getAuthGuard();
        $model = getModelForGuard($guard);

        if ($model === null || ! is_a($model, Model::class, true) || ! in_array(HasRoles::class, class_uses_recursive($model), true)) {
            return $this->stop("The guard {$guard} has no user model that uses spatie's HasRoles trait, so its users cannot hold a role.");
        }

        $guards = Guard::getNames(new $model);

        if (! $guards->contains($guard)) {
            return $this->stop("{$model} holds roles of the guard {$guards->implode(', ')} and none of {$guard}.");
        }

        return $this->option('revoke') ? $this->revoke($model, $name, $guard) : $this->give($model, $name, $guard, $panel);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function give(string $model, string $name, string $guard, Panel $panel): int
    {
        $user = $this->option('user') === null && ! $model::query()->exists()
            ? $this->firstUser($model, $panel)
            : $this->user($model, 'Who gets the role?');

        if (is_string($user)) {
            return $this->stop($user);
        }

        if (SuperAdmin::holds($user)) {
            $this->close([self::who($user).' is a super admin already.']);

            return self::SUCCESS;
        }

        $role = $this->role($name, $guard);

        if (! SuperAdmin::isRole($role)) {
            return $this->stop("This database takes {$role->getAttributes()['name']}, a role that is there on {$guard}, for the same name. It makes nobody a super admin. Rename it, or name it in config/fin-protector.php.");
        }

        if ($role->wasRecentlyCreated) {
            $this->say(['left' => 'Created', 'right' => "role {$name} on {$guard}"]);
        }

        if (method_exists($user, 'assignRole')) {
            $user->assignRole($role);
        }

        $this->close([self::who($user)." is a super admin now: {$name} on {$guard}.", ...$this->closedScreens()]);

        return self::SUCCESS;
    }

    /**
     * Takes the role from one user, on every guard they hold it.
     *
     * @param  class-string<Model>  $model
     */
    private function revoke(string $model, string $name, string $guard): int
    {
        $held = null;

        if ($this->option('user') === null) {
            $there = array_filter(array_column($this->holders($name), 'user'));
            $held = array_filter($there, static fn (Model $user): bool => $user->getMorphClass() === (new $model)->getMorphClass());

            // A search with nobody to offer would ask until somebody stops it.
            if ($held === []) {
                $this->close($there === [] ? ['Nobody is a super admin, so there is nothing to take away.'] : [
                    "No user of the guard {$guard} is a super admin, so there is nothing to take away from them.",
                    'Users of another guard hold the role: php artisan fin-protector:super-admin --list shows them. Where a panel signs them in, name it with --panel.',
                ]);

                return self::SUCCESS;
            }
        }

        $user = $this->user($model, 'Who loses the role?', $held);

        if (is_string($user)) {
            return $this->stop($user);
        }

        if (! SuperAdmin::holds($user)) {
            $this->close([self::who($user).' is no super admin, so nothing was changed.']);

            return self::SUCCESS;
        }

        foreach ($user->getRelation('roles')->filter(SuperAdmin::isRole(...)) as $role) {
            // spatie 8 throws for a role of a guard the user model has no more. It is taken all the same: whoever holds it is a super admin.
            if (method_exists($user, 'removeRole') && Guard::getNames($user)->contains($role->getAttribute('guard_name'))) {
                $user->removeRole($role);
            } elseif (method_exists($user, 'roles')) {
                $user->roles()->detach($role);
            }
        }

        $this->close([
            self::who($user).' is no longer a super admin.',
            ...($this->superAdmins($this->holders($name)) === 0 ? ['Nobody is a super admin now. '.self::MAKE_ONE] : []),
        ]);

        return self::SUCCESS;
    }

    private function list(string $name): int
    {
        $holders = $this->holders($name);

        foreach ($holders as $holder) {
            $this->say(['left' => $holder['who'], 'right' => $holder['role']]);
        }

        $count = $this->superAdmins($holders);

        $this->close([match ($count) {
            0 => 'Nobody is a super admin. '.self::MAKE_ONE,
            1 => "1 user holds {$name}.",
            default => "{$count} users hold {$name}.",
        }]);

        return self::SUCCESS;
    }

    /**
     * The panel whose guard and users are meant, or the line that says why
     * there is none.
     */
    private function panel(): Panel|string
    {
        $id = $this->option('panel');

        if (is_string($id)) {
            return Filament::getPanels()[$id] ?? "No panel has the id {$id}.";
        }

        if (count(RoleForm::guards()) > 1) {
            return 'The panels use more than one guard. Name a panel with --panel: '.implode(', ', array_map(static fn (Panel $panel): string => "{$panel->getId()} ({$panel->getAuthGuard()})", Filament::getPanels())).'.';
        }

        return Filament::getDefaultPanel();
    }

    /**
     * The user that was named, or is picked now, or the line that says why
     * there is none.
     *
     * @param  class-string<Model>  $model
     * @param  array<Model>|null  $of  the users to pick from, everyone where it is null
     */
    private function user(string $model, string $question, ?array $of = null): Model|string
    {
        $value = $this->option('user');

        if (is_string($value)) {
            return $this->named($model, $value);
        }

        if (! $this->canAsk()) {
            return 'Name the user with --user, by id or email address.';
        }

        return $this->byId($model, (string) search($question, fn (?string $text): array => $this->offered($model, (string) $text, $of)));
    }

    /**
     * Giving looks at the users as the app shows them. Taking away looks
     * past the app's scopes, so a holder one of them hides can lose the role.
     *
     * @param  class-string<Model>  $model
     *
     * @return Builder<Model>
     */
    private function users(string $model): Builder
    {
        return $this->option('revoke') ? $model::query()->withoutGlobalScopes() : $model::query();
    }

    /**
     * An address where the value holds an @, and else an id: on MySQL one
     * query for both would take 1x@example.test for the user 1.
     *
     * @param  class-string<Model>  $model
     */
    private function named(string $model, string $value): Model|string
    {
        if (! str_contains($value, '@')) {
            return $this->byId($model, $value);
        }

        $new = new $model;

        if (! $new->getConnection()->getSchemaBuilder()->hasColumn($new->getTable(), 'email')) {
            return 'The table of the users has no email column: name the user by id.';
        }

        // No limit() here: what the database finds is not yet who was named.
        $users = $this->users($model)->where('email', $value)->get()->filter(static fn (Model $user): bool => self::isSame($user->getAttributes()['email'] ?? null, $value));

        return match ($users->count()) {
            0 => "No user with the email address {$value} is found.",
            1 => $users->firstOrFail(),
            default => "More than one user has the email address {$value}: name one by id.",
        };
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function byId(string $model, string $id): Model|string
    {
        $isNumber = in_array((new $model)->getKeyType(), ['int', 'integer'], true);
        $user = $isNumber && ! ctype_digit($id) ? null : $this->users($model)->whereKey($id)->first();

        return $user !== null && self::isSame($user->getKey(), $id) ? $user : "No user with the id {$id} is found.";
    }

    /**
     * Whether what the database found is what was asked for. MySQL takes an
     * accent for no difference, so it finds josé@example.test for
     * jose@example.test, and that is another person. Capitals are left to
     * the database.
     */
    private static function isSame(mixed $stored, string $value): bool
    {
        return mb_strtolower((string) $stored) === mb_strtolower($value);
    }

    /**
     * What the search offers for what was typed: ten users at most.
     *
     * @param  class-string<Model>  $model
     * @param  array<Model>|null  $of
     *
     * @return array<int|string, string>
     */
    private function offered(string $model, string $text, ?array $of): array
    {
        $new = new $model;
        $columns = array_intersect(['name', 'email'], $new->getConnection()->getSchemaBuilder()->getColumnListing($new->getTable()));

        return $this->users($model)
            ->when($of !== null, static fn (Builder $users): Builder => $users->whereKey(array_map(static fn (Model $user): mixed => $user->getKey(), $of ?? [])))
            ->when($text !== '' && $columns !== [], static fn (Builder $users): Builder => $users->where(static function (Builder $any) use ($columns, $text): void {
                foreach ($columns as $column) {
                    $any->orWhereLike($column, '%'.$text.'%');
                }
            }))
            ->limit(10)
            ->get()
            ->mapWithKeys(static fn (Model $user): array => [$user->getKey() => self::who($user)])
            ->all();
    }

    /**
     * The first user of an app, made by Filament's own command, or the line
     * that says why there is none.
     *
     * @param  class-string<Model>  $model
     */
    private function firstUser(string $model, Panel $panel): Model|string
    {
        if (! $this->canAsk()) {
            return 'This app has no user yet. Make one with php artisan make:filament-user, then run this command with --user.';
        }

        $this->plain('This app has no user yet, so Filament makes one first.');

        $made = [];

        // Not the newest row: a key may be no number, and a scope of the app's may hide a new user. And every one,
        // not the first: a listener of the app's that makes a second user is heard before this one.
        Event::listen('eloquent.created: '.$model, static function (Model $user) use (&$made): void {
            $made[] = $user;
        });

        try {
            $this->call('make:filament-user', ['--panel' => $panel->getId()]);
        } catch (Throwable $thrown) {
            // Its class and nothing else of it: the message can hold the whole insert, with the hashed password in it.
            return "Filament's command ended in an error (".class_basename($thrown).'), so nobody got the role. Make the first user the way your app does it, then run this command with --user.';
        }

        return match (count($made)) {
            0 => 'Filament made no user, so nobody got the role.',
            1 => $made[0],
            default => 'More than one user was made, so nobody got the role. Run this command again and name one with --user.',
        };
    }

    /**
     * The role of that name on the guard, made where it is missing. What
     * comes back can carry another spelling, where the database takes the
     * two for one name, so the caller asks SuperAdmin about it.
     */
    private function role(string $name, string $guard): Model
    {
        $class = app(PermissionRegistrar::class)->getRoleClass();
        $find = static function () use ($class, $name, $guard): ?Model {
            $roles = $class::query()->where('name', $name)->where('guard_name', $guard)->get();

            return $roles->first(SuperAdmin::isRole(...)) ?? $roles->first();
        };

        try {
            return $find() ?? $class::findOrCreate($name, $guard);
        } catch (UniqueConstraintViolationException $thrown) {
            // Another run made it in between.
            return $find() ?? throw $thrown;
        }
    }

    /**
     * Everyone the role's rows name, on every guard. The user is null where
     * the row is there and the user is gone. Everything that has to know who
     * is there reads it here.
     *
     * @return list<array{who: string, role: string, user: Model|null}>
     */
    private function holders(string $name): array
    {
        $registrar = app(PermissionRegistrar::class);
        $key = (string) config('permission.column_names.model_morph_key');
        $holders = [];

        foreach ($registrar->getRoleClass()::query()->where('name', $name)->orderBy('guard_name')->get()->filter(SuperAdmin::isRole(...)) as $role) {
            $rows = $role->getConnection()
                ->table((string) config('permission.table_names.model_has_roles'))
                ->where($registrar->pivotRole, $role->getKey())
                ->orderBy($key)
                ->get(['model_type', $key]);

            foreach ($rows->groupBy('model_type') as $type => $of) {
                $model = Relation::getMorphedModel((string) $type) ?? (string) $type;
                $users = is_a($model, Model::class, true)
                    ? $model::query()->withoutGlobalScopes()->findMany($of->pluck($key))->keyBy(static fn (Model $user): string => (string) $user->getKey())
                    : collect();

                foreach ($of as $row) {
                    $user = $users->get((string) $row->{$key});

                    $holders[] = [
                        'who' => $user === null ? class_basename($model)." {$row->{$key}} (gone)" : self::who($user),
                        'role' => "{$name} on {$role->getAttribute('guard_name')}",
                        'user' => $user,
                    ];
                }
            }
        }

        return $holders;
    }

    /**
     * How many users among the holders are there and not deleted, each
     * counted once however many guards they hold it on. A soft-deleted user
     * keeps the role and can lose it here, but cannot sign in: an app with no
     * other super admin has none.
     *
     * @param  list<array{who: string, role: string, user: Model|null}>  $holders
     */
    private function superAdmins(array $holders): int
    {
        $there = array_filter(array_column($holders, 'user'), static fn (?Model $user): bool => $user !== null && ! self::isDeleted($user));

        return count(array_unique(array_map(static fn (Model $user): string => $user->getMorphClass().' '.$user->getKey(), $there)));
    }

    private static function isDeleted(Model $user): bool
    {
        return method_exists($user, 'trashed') && $user->trashed();
    }

    /**
     * A super admin passes every policy, and the Roles screen stays closed
     * where the role model has none. A plugin puts the package's own in place
     * when its panel boots, which no command does, so each is asked here.
     *
     * @return list<string>
     */
    private function closedScreens(): array
    {
        if (Gate::getPolicyFor(app(PermissionRegistrar::class)->getRoleClass()) !== null) {
            return [];
        }

        $closed = array_keys(array_filter(Filament::getPanels(), static fn (Panel $panel): bool => FinProtectorPlugin::on($panel)?->registersRolePolicy() === false));

        return $closed === [] ? [] : ['The Roles screen stays closed on '.implode(', ', $closed).': the role model has no policy. Call registerRolePolicy() on the plugin.'];
    }

    private static function who(Model $user): string
    {
        $stored = $user->getAttributes();
        $name = $stored['email'] ?? $stored['name'] ?? null;

        return class_basename($user).' '.$user->getKey().($name === null ? '' : " ({$name})").(self::isDeleted($user) ? ' (deleted)' : '');
    }

    /**
     * Whether somebody can answer. Symfony calls a pipe interactive, so the
     * terminal itself is asked as well.
     */
    private function canAsk(): bool
    {
        return $this->input->isInteractive() && ($this->laravel->runningUnitTests() || (defined('STDIN') && stream_isatty(STDIN)));
    }

    /**
     * Says why it cannot do what was asked. An empty line is one with nothing
     * on it.
     */
    private function stop(string ...$lines): int
    {
        foreach ($lines as $line) {
            $line === '' ? $this->newLine() : $this->plain($line);
        }

        $this->newLine();

        return self::INVALID;
    }
}

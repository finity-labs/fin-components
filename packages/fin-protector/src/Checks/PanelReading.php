<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Generator\RowPlan;
use FinityLabs\FinProtector\Registry\KeyResolver;
use FinityLabs\FinProtector\Registry\PanelAccess;
use FinityLabs\FinProtector\Registry\PanelAccessInspector;
use FinityLabs\FinProtector\Registry\PanelContext;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use ReflectionClass;
use ReflectionMethod;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * What is to say of each panel's access permission: whether the user model
 * of the panel's guard asks for it, whether Filament asks that model at
 * all, what the settings leave closed or without a box, whether a role
 * holds it, and how many of the users who get in today it would refuse.
 */
final class PanelReading
{
    /**
     * How many users one statement of the count reads.
     */
    public const CHUNK = 500;

    private const CLOSED = 'its access key cannot be a permission name (%s), so no role can be given it and only a super admin gets in';

    private const CLOSED_ONCE_ASKED = 'its access key cannot be a permission name (%s), so no role can be given it: once it is asked for, only a super admin gets in';

    private const CORRECT_THE_KEY = 'correct the key under panels in config/fin-protector.php or in the plugin\'s accessPermission()';

    private const LEFT_OUT = 'the panel is under exclude_panels, so the editor has no box for %s: a role that holds it still gets in, and no role can be given it there';

    private const LEFT_OUT_ONCE_ASKED = 'the panel is under exclude_panels, so the editor has no box for %s: once it is asked for, a role that holds it gets in, and no role can be given it there';

    private const TAKE_IT_OUT = 'take the panel out of exclude_panels, or set its access to false under panels in config/fin-protector.php or in the plugin\'s accessPermission(), so that it asks for no permission';

    private const NOT_READ = 'the user model of its guard could not be read (%s), so nothing is said of who asks for %s';

    private const ACCEPT_IT = 'accept the finding once canAccessPanel() of the guard\'s users asks for the permission';

    private const NO_INTERFACE = 'has canAccessPanel() and does not implement Filament\'s FilamentUser, so Filament never asks it: every signed-in user gets in where APP_ENV is local, and nobody anywhere else';

    private const IMPLEMENT_IT = 'add "implements FilamentUser" to the class';

    private const NO_METHOD = '%s has no canAccessPanel(), so nothing asks for %s';

    private const DOES_NOT_ASK = 'canAccessPanel() of %s does not ask for %s, so its box decides nothing yet';

    private const USE_THE_TRAIT = 'put the HasPanelAccess trait on the model, or call $this->hasPanelPermission($panel) in its canAccessPanel()';

    private const HELPER_HIDDEN = 'canAccessPanel() of %s calls a hasPanelPermission() that is not the trait\'s own, so nothing asks for %s and its box decides nothing yet';

    private const RENAME_IT = 'rename or remove the hasPanelPermission() that hides the trait\'s on %s, so that the call reaches the trait';

    private const FILAMENT_DECIDES = 'asks for no access permission: the package asks for nothing here, and Filament never asks the user model of the guard %s, so every signed-in user gets in where APP_ENV is local, and nobody anywhere else';

    private const OPEN_TO_ALL = 'asks for no access permission: open to everyone of the guard %s';

    private const MODEL_DECIDES = 'asks for no access permission: the package asks for nothing here, and the user model of the guard %s decides who gets in';

    private const UNHELD = 'no role holds %s: only a super admin, or a user who was given it directly, can open the panel';

    private const UNHELD_ONCE_ASKED = 'no role holds %s: once it is asked for, only a super admin, or a user who was given it directly, can open the panel';

    private const TICK_IT = 'tick its box on the roles that open the panel, on the Roles screen';

    private const REFUSED = '%s would be refused once %s is asked for';

    private const THREW = '; %d could not be asked, canAccessPanel() threw';

    private const TICK_FIRST = 'tick its box on their roles, on the Roles screen, before the user model asks for it';

    private const NOT_COUNTED = 'its users could not be counted (%s), so nothing is said of who would be refused once %s is asked for';

    private const RUN_IT_AGAIN = 'run the check again where the users of the guard can be read';

    private const HIDDEN = 'the model\'s own query gives none of its %s from the console, where a global scope hides them, so nothing is said of who would be refused once %s is asked for';

    private const NOBODY_IN = 'canAccessPanel() let none of the %s in when the check asked it from the console, so nothing is said of who would be refused once %s is asked for: a rule that needs a signed-in user or a request cannot be answered there';

    private const SEE_YOURSELF = 'compare who gets in today with the roles that hold the permission yourself, before the user model asks for it';

    private const TAKE_IT_OUT_FIRST = 'take the panel out of exclude_panels and tick its box on their roles, or set its access to false under panels in config/fin-protector.php or in the plugin\'s accessPermission(), before the user model asks for it';

    public function __construct(
        private readonly PermissionTree $tree,
        private readonly PanelAccess $access,
        private readonly PanelAccessInspector $inspector,
        private readonly HostLayout $layout,
        private readonly PanelContext $context,
        private readonly PermissionRegistrar $registrar,
    ) {}

    /**
     * What only the database knows: whether a role holds a panel's row, and
     * how many of the users today's canAccessPanel() lets in the permission
     * would refuse. A super admin and a user who was given the permission
     * directly pass, so neither is counted.
     *
     * Each user model is read once, in chunks, and its method is asked for
     * each user once per panel that is to be asked: a panel set to false, one
     * closed by its key and one whose key the method already names are asked
     * of nobody. Nothing is said where the rows could not be read, nor of a
     * panel whose key cannot be a permission name.
     *
     * The method is asked from where the check runs, with no request and
     * nobody signed in. A count that says nothing is a finding: one that
     * could not be made, one where a global scope hid every user, and one
     * in which the method let none of the users in.
     *
     * @param  list<RowPlan>  $rowPlans  empty where the rows could not be read
     *
     * @return list<CheckFinding>
     */
    public function people(array $rowPlans): array
    {
        // The state is the database's, so every guard has the same one.
        if ($rowPlans === [] || $rowPlans[0]->state !== RowsState::Ready) {
            return [];
        }

        $panels = array_filter($this->asking(), static fn (array $panel): bool => $panel['key'] !== null && $panel['reading']['model'] !== null);
        $users = $toCount = $counts = $findings = [];

        foreach ($panels as $id => $panel) {
            $reading = $panel['reading'];
            $model = (string) $reading['model'];
            $users[$model] ??= $this->usersOf($model);

            if ($reading['isFilamentUser'] && $reading['state'] !== PanelAccessInspector::NONE && ! $panel['asks']) {
                $toCount[$model][$id] = $panel['panel'];
            }
        }

        foreach ($toCount as $model => $asked) {
            $found = $users[$model]['found'];

            try {
                $counts += match (true) {
                    is_string($found) => array_fill_keys(array_keys($asked), $found),
                    $found === 0 => [],
                    default => $this->count($model, $asked, $found),
                };
            } catch (Throwable $thrown) {
                $counts += array_fill_keys(array_keys($asked), self::why($thrown));
            }
        }

        foreach ($panels as $id => $panel) {
            $key = (string) $panel['key'];
            $guard = $panel['guard'];
            $model = (string) $panel['reading']['model'];
            ['found' => $found, 'all' => $all] = $users[$model];
            $counted = $counts[$id] ?? null;
            $tail = is_array($counted) && $counted['threw'] > 0 ? sprintf(self::THREW, $counted['threw']) : '';
            // A count that says nothing is a finding of its own, so that no line reads as "nobody would be refused" where nobody could be asked.
            $unsaid = match (true) {
                is_string($counted) => [sprintf(self::NOT_COUNTED, $counted, $key), self::RUN_IT_AGAIN],
                isset($toCount[$model][$id]) && $found === 0 && $all !== 0 => [sprintf(self::HIDDEN, is_int($all) ? self::users($all) : 'users', $key), self::SEE_YOURSELF],
                is_array($counted) && $counted['in'] === 0 => [sprintf(self::NOBODY_IN, self::users($counted['asked']), $key).$tail, self::SEE_YOURSELF],
                default => null,
            };

            if ($unsaid !== null) {
                $findings[] = new CheckFinding(CheckType::UsersRefused, $id, $unsaid[0], $unsaid[1], guard: $guard, model: $model);
                $counted = null;
            }

            if (! $this->isHeld($key, $guard)) {
                // An app with no user yet is told nothing of a row no role holds. The users are counted without the model's global scopes here: a scope that hides them from the console does not make the app one without users.
                if ($all !== 0) {
                    $findings[] = new CheckFinding(
                        CheckType::PanelUnheld,
                        $id,
                        sprintf($panel['asks'] ? self::UNHELD : self::UNHELD_ONCE_ASKED, $key).(is_array($counted) ? '; '.self::ofThoseIn($counted).' would be refused'.$tail : ''),
                        $panel['hasNoBox'] ? self::TAKE_IT_OUT : self::TICK_IT,
                        guard: $guard,
                        model: $model,
                        count: $counted['refused'] ?? null,
                    );
                }
            } elseif (is_array($counted) && ($counted['refused'] > 0 || $counted['threw'] > 0)) {
                $findings[] = new CheckFinding(
                    CheckType::UsersRefused,
                    $id,
                    sprintf(self::REFUSED, self::ofThoseIn($counted), $key).$tail,
                    $panel['hasNoBox'] ? self::TAKE_IT_OUT_FIRST : self::TICK_FIRST,
                    guard: $guard,
                    model: $model,
                    count: $counted['refused'],
                );
            }
        }

        return $findings;
    }

    /**
     * What takes no statement to know: who asks, and what the settings
     * leave closed or without a box.
     *
     * @return list<CheckFinding>
     */
    public function findings(): array
    {
        $findings = $withoutInterface = [];

        foreach ($this->asking() as $id => $panel) {
            $guard = $panel['guard'];
            $key = $panel['key'];
            $named = $key ?? 'its access permission';
            $reading = $panel['reading'];

            // What each leaves closed is true from the day the user model asks. Until then the model's own rule decides, and the text says "once".
            if ($key === null) {
                $findings[] = new CheckFinding(CheckType::PanelClosed, $id, sprintf($panel['asks'] ? self::CLOSED : self::CLOSED_ONCE_ASKED, $panel['refusal']), self::CORRECT_THE_KEY, guard: $guard);
            } elseif ($panel['hasNoBox']) {
                $findings[] = new CheckFinding(CheckType::NoBox, $id, sprintf($panel['asks'] ? self::LEFT_OUT : self::LEFT_OUT_ONCE_ASKED, $key), self::TAKE_IT_OUT, guard: $guard);
            }

            if ($reading['state'] === PanelAccessInspector::UNREAD) {
                $findings[] = new CheckFinding(CheckType::UserModelNotRead, $id, sprintf(self::NOT_READ, $reading['why'], $named), self::ACCEPT_IT, guard: $guard);

                continue;
            }

            $model = (string) $reading['model'];
            $hasMethod = $reading['state'] !== PanelAccessInspector::NONE;
            $file = $reading['file'] === null ? null : $this->layout->relative($reading['file']);

            if (! $reading['isFilamentUser'] && $hasMethod) {
                $withoutInterface[$model] ??= new CheckFinding(CheckType::NoFilamentUser, $model, self::NO_INTERFACE, self::IMPLEMENT_IT, file: $file, model: $model);

                continue;
            }

            if (! $panel['asks'] && $reading['hidesTheHelper']) {
                // Such a model has the trait and makes the call already, so it is told what stands between the call and the trait.
                $findings[] = new CheckFinding(CheckType::NotEnforced, $id, sprintf(self::HELPER_HIDDEN, $model, $named), sprintf(self::RENAME_IT, $model), file: $file, guard: $guard, model: $model);
            } elseif (! $panel['asks']) {
                $findings[] = new CheckFinding(
                    CheckType::NotEnforced,
                    $id,
                    sprintf($hasMethod ? self::DOES_NOT_ASK : self::NO_METHOD, $model, $named),
                    self::USE_THE_TRAIT,
                    file: $file,
                    guard: $guard,
                    model: $model,
                );
            }
        }

        // A model Filament never asks is said also where none of its panels asks for a permission: who gets in there is Filament's rule, not the model's.
        foreach (Filament::getPanels() as $panel) {
            $reading = $this->inspector->inspect($panel, null);
            $model = $reading['model'];

            if ($model === null || ! $this->access->isOpen($panel) || $reading['isFilamentUser'] || $reading['state'] === PanelAccessInspector::NONE) {
                continue;
            }

            $withoutInterface[$model] ??= new CheckFinding(CheckType::NoFilamentUser, $model, self::NO_INTERFACE, self::IMPLEMENT_IT, file: $reading['file'] === null ? null : $this->layout->relative($reading['file']), model: $model);
        }

        return [...$findings, ...array_values($withoutInterface)];
    }

    /**
     * A panel that asks for no permission, each in a line of its own. Where
     * the trait's own method is the one in force for the guard's users, the
     * panel is open to all of them. Where the user model lacks Filament's
     * interface, Filament asks it nothing and its own rule for such a model
     * holds. Anywhere else the user model's own rule still decides, and so
     * it does where a method of the model's stands around the trait's. The
     * line says which.
     *
     * @return list<CheckFinding>
     */
    public function notes(): array
    {
        $notes = [];

        foreach (Filament::getPanels() as $id => $panel) {
            if (! $this->access->isOpen($panel)) {
                continue;
            }

            $guard = $panel->getAuthGuard();
            $reading = $this->inspector->inspect($panel, null);
            $text = match (true) {
                $reading['model'] !== null && ! $reading['isFilamentUser'] => self::FILAMENT_DECIDES,
                $reading['isFilamentUser'] && self::isTheTraitsOwn((string) $reading['model']) => self::OPEN_TO_ALL,
                default => self::MODEL_DECIDES,
            };

            $notes[] = new CheckFinding(CheckType::PanelOpen, (string) $id, sprintf($text, $guard), guard: $guard);
        }

        return $notes;
    }

    /**
     * Whether the canAccessPanel() in force on the model is the trait's own
     * method. A child's method that adds a condition of its own and then
     * hands on to the trait's is read as asking for the permission, and it
     * is not the trait answering alone.
     */
    private static function isTheTraitsOwn(string $model): bool
    {
        return method_exists($model, 'canAccessPanel')
            && (new ReflectionMethod($model, 'canAccessPanel'))->getFileName() === (new ReflectionClass(HasPanelAccess::class))->getFileName();
    }

    /**
     * Asks today's canAccessPanel() of every user the model's own query
     * gives, and of each one it lets in whether the Gate on the panel's
     * guard would. The model's global scopes stay on, as they are on when
     * Laravel looks a user up at a login. What a method writes on the
     * model's connection is not kept: each chunk is asked inside a
     * transaction of its own that is rolled back, so no lock outlives a
     * chunk. The users and the permissions are read outside of it. A user
     * whose method throws is counted as not asked, and what it wrote is
     * taken back at once. Each rollback goes to the level the chunk found,
     * so a transaction a method began and left open goes with it, and one
     * the caller holds is never touched.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, Panel>  $panels  the panels to ask, by id
     * @param  int  $there  how many users there were before the pass: a method that adds users cannot keep it going
     *
     * @return array<string, array{in: int, refused: int, threw: int, asked: int}> asked is how many users the pass asked, the same for every panel
     */
    private function count(string $model, array $panels, int $there): array
    {
        $counted = array_fill_keys(array_keys($panels), ['in' => 0, 'refused' => 0, 'threw' => 0, 'asked' => 0]);
        $relations = array_values(array_filter(['roles', 'permissions'], static fn (string $relation): bool => method_exists($model, $relation)));
        $connection = (new $model)->getConnection();
        $asked = 0;

        // The permissions are read here, before the first question, so that no transaction of the pass holds that reading.
        $this->registrar->getPermissions();

        $model::query()->with($relations)->chunkById(self::CHUNK, function (Collection $users) use ($panels, $there, $connection, &$counted, &$asked): bool {
            $level = $connection->transactionLevel();
            $connection->beginTransaction();

            try {
                /** @var Collection<int, Model&FilamentUser> $users */
                foreach ($users as $user) {
                    if ($asked >= $there) {
                        return false;
                    }

                    $asked++;

                    foreach ($panels as $id => $panel) {
                        try {
                            $refuses = $this->context->within($panel, fn (): ?bool => $user->canAccessPanel($panel) === true ? ! $this->access->allows($user, $panel) : null);
                        } catch (Throwable) {
                            $counted[$id]['threw']++;

                            // A statement that failed leaves the transaction unusable on some databases, so the next question gets a new one.
                            $connection->rollBack($level);
                            $connection->beginTransaction();

                            continue;
                        }

                        if ($refuses !== null) {
                            $counted[$id]['in']++;
                            $counted[$id]['refused'] += (int) $refuses;
                        }
                    }
                }

                return true;
            } finally {
                $connection->rollBack($level);
            }
        });

        return array_map(static fn (array $one): array => [...$one, 'asked' => $asked], $counted);
    }

    /**
     * How many users the model's own query gives, and how many there are
     * without its global scopes, or why they cannot be read, on one line.
     * A model without a global scope is asked once.
     *
     * @param  class-string<Model>|string  $model
     *
     * @return array{found: int|string, all: int|string}
     */
    private function usersOf(string $model): array
    {
        try {
            $found = $model::query()->toBase()->count();
        } catch (Throwable $thrown) {
            $found = self::why($thrown);
        }

        if (! is_int($found) || (new $model)->getGlobalScopes() === []) {
            return ['found' => $found, 'all' => $found];
        }

        try {
            return ['found' => $found, 'all' => $model::query()->withoutGlobalScopes()->toBase()->count()];
        } catch (Throwable $thrown) {
            return ['found' => $found, 'all' => self::why($thrown)];
        }
    }

    /**
     * Whether a role holds the panel's row. The row is looked up by its own
     * name and not taken from the row plans, which know only the keys the
     * editor offers: a panel under exclude_panels has none there. The name
     * is compared again here, since a database can answer with a row in
     * another spelling, and that row opens nothing.
     */
    private function isHeld(string $key, string $guard): bool
    {
        $permissions = $this->registrar->getPermissionClass()::query();
        $rows = $permissions->toBase()->where('name', $key)->where('guard_name', $guard)->get(['id', 'name', 'guard_name'])
            ->filter(static fn (object $row): bool => $row->name === $key && $row->guard_name === $guard)
            ->pluck('id');

        return $rows->isNotEmpty() && $permissions->getConnection()
            ->table((string) config('permission.table_names.role_has_permissions'))
            ->whereIn($this->registrar->pivotPermission, $rows->all())
            ->exists();
    }

    /**
     * @param  array{in: int, refused: int, threw: int, asked: int}  $counted
     */
    private static function ofThoseIn(array $counted): string
    {
        return $counted['refused'].' of the '.($counted['in'] === 1 ? '1 user who gets in today' : $counted['in'].' users who get in today');
    }

    private static function users(int $number): string
    {
        return $number === 1 ? '1 user' : $number.' users';
    }

    private static function why(Throwable $thrown): string
    {
        return rtrim(Text::oneLine($thrown->getMessage()), '.');
    }

    /**
     * Every panel that asks for a permission, with what it asks for and how
     * the user model of its guard was read.
     *
     * hasNoBox is true for a panel under exclude_panels whose key the editor
     * offers nowhere on its guard. A key that is a custom entry's too, or
     * another panel's, has its box there.
     *
     * @return array<string, array{panel: Panel, guard: string, key: string|null, refusal: string|null, hasNoBox: bool, reading: array{state: string, model: string|null, why: string|null, isFilamentUser: bool, usesTheTrait: bool, hidesTheHelper: bool, file: string|null}, asks: bool}>
     */
    private function asking(): array
    {
        $asking = [];
        $leftOut = KeyResolver::listOf('exclude_panels');

        foreach (Filament::getPanels() as $id => $panel) {
            $setting = $this->access->of($panel);

            // A panel that asks for none has a note, and nothing else is said of it.
            if ($setting['name'] === null) {
                continue;
            }

            $reading = $this->inspector->inspect($panel, $setting['key']);

            $asking[(string) $id] = [
                'panel' => $panel,
                'guard' => $panel->getAuthGuard(),
                'key' => $setting['key'],
                'refusal' => $setting['refusal'],
                'hasNoBox' => in_array((string) $id, $leftOut, true) && ! in_array($setting['key'], $this->tree->offered($panel->getAuthGuard()), true),
                'reading' => $reading,
                'asks' => PanelAccessInspector::asks($reading),
            ];
        }

        return $asking;
    }
}

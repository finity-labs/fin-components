<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\CheckResult;
use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\PolicyOwnership;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Generator\PolicyFacts;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Policies\RolePolicy;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

/**
 * What the policy plans know, as findings of the check: a model with no
 * policy, a method that is missing, not public, on an old key or open to
 * everyone, a policy that cannot be made or is gone, and the notes on the
 * developer's own rules.
 *
 * A test picks the findings it is about by type and subject, and asserts a
 * whole list only where the list is its subject. No test here hands over the
 * row plans, but for those that read the whole result.
 */

/** The sentence every line of a package's model with no policy carries. */
const FIN_PROTECTOR_CONSOLE = 'a policy that only a panel registers is not seen from the console';

/**
 * The errors and warnings the real plans give, or the plans handed over,
 * with no row plan.
 *
 * @param  list<PolicyPlan>|null  $plans
 *
 * @return list<CheckFinding>
 */
function finProtectorPolicyFound(?array $plans = null): array
{
    $plans ??= app(PolicyPlanner::class)->plan();

    return app(Checker::class)->found($plans, app(RegistrationPlanner::class)->plan($plans), []);
}

/**
 * The findings of one type, or of one type and one subject.
 *
 * @param  list<CheckFinding>  $found
 *
 * @return list<CheckFinding>
 */
function finProtectorPolicyOf(array $found, CheckType $type, ?string $subject = null): array
{
    return array_values(array_filter(
        $found,
        static fn (CheckFinding $finding): bool => $finding->type === $type && ($subject === null || $finding->subject === $subject),
    ));
}

/**
 * The one finding of a type on a subject, with its level held.
 *
 * @param  list<CheckFinding>  $found
 */
function finProtectorPolicyOne(array $found, CheckType $type, string $subject, CheckLevel $level = CheckLevel::Error): CheckFinding
{
    $of = finProtectorPolicyOf($found, $type, $subject);

    expect($of)->toHaveCount(1)
        ->and($of[0]->level())->toBe($level);

    return $of[0];
}

/**
 * The type and the subject of each finding.
 *
 * @param  list<CheckFinding>  $found
 *
 * @return list<array{0: string, 1: string}>
 */
function finProtectorPolicyList(array $found): array
{
    return array_map(static fn (CheckFinding $finding): array => [$finding->type->value, $finding->subject], $found);
}

/**
 * What the whole check finds of one type.
 *
 * @return list<CheckFinding>
 */
function finProtectorPolicyNotes(CheckType $type): array
{
    return finProtectorPolicyOf(app(Checker::class)->result()->findings, $type);
}

/**
 * One method of a policy with the line given as its body.
 */
function finProtectorPolicyMethodText(string $name, string $line, string $visibility = 'public', string $parameters = 'User $user'): string
{
    return "    {$visibility} function {$name}({$parameters})\n    {\n        {$line}\n    }\n\n";
}

/**
 * A policy of the app, below the root namespace. Returns its class.
 */
function finProtectorPolicyFile(HostTree $tree, string $name, string $body): string
{
    $tree->policy($name, finProtectorPolicyCode($tree->root.$name, $body, [User::class]));

    return $tree->root.$name;
}

/**
 * A package's model of the tree.
 */
function finProtectorPolicyPackageModel(HostTree $tree, string $name = 'Media', string $package = 'acme/media', string $prefix = 'Acme'): string
{
    return $tree->packageModel($package, "{$prefix}{$tree->id}\\Media\\", 'Models\\'.$name);
}

/**
 * A package's own policy for its model, registered as the package's provider
 * registers it.
 */
function finProtectorPolicyOfPackage(HostTree $tree, string $model, string $body): string
{
    $class = str_replace('\\Models\\', '\\Policies\\', $model).'Policy';

    $tree->file('vendor/acme/media/src/Policies/'.class_basename($class).'.php', finProtectorPolicyCode($class, $body, [User::class]));

    Gate::policy($model, $class);

    return $class;
}

/**
 * A resource that declares no ability.
 */
function finProtectorPolicySilent(HostTree $tree, string $model): string
{
    $class = $tree->resource($model);

    config()->set('fin-protector.overrides', [
        ...(array) config('fin-protector.overrides', []),
        $class => ['except' => ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']],
    ]);
    FinProtector::forget();

    return $class;
}

/**
 * A resource whose two abilities both get no policy method: one whose key is
 * made of digits, one that is no method's name.
 */
function finProtectorPolicyRefused(HostTree $tree, string $model): string
{
    return $tree->resource($model, only: ['viewAny'], add: ['before'], keys: ['viewAny' => '123']);
}

/**
 * The role screen on the desk, with registerRolePolicy() on. Returns the
 * role model and the keys its resource declares.
 *
 * @return array{0: string, 1: array<string, string>}
 */
function finProtectorPolicyRoles(HostTree $tree): array
{
    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy());
    FinProtector::forget();

    return [app(PermissionRegistrar::class)->getRoleClass(), finProtectorKeysOf($tree, RoleResource::class)];
}

/**
 * The host's own policy for the role model: every declared method names its
 * key, but for the lines given, and without the methods left out. A line
 * that begins with "private " makes its method private.
 *
 * @param  array<string, string>  $keys
 * @param  array<string, string>  $lines  method => its line
 * @param  list<string>  $without
 */
function finProtectorPolicyOfRoles(HostTree $tree, string $role, array $keys, array $lines = [], array $without = []): string
{
    $body = '';

    foreach (array_diff_key($keys, array_flip($without)) as $name => $key) {
        $line = $lines[$name] ?? "return \$user->can('{$key}');";
        $private = str_starts_with($line, 'private ');

        $body .= finProtectorPolicyMethodText($name, $private ? substr($line, 8) : $line, $private ? 'private' : 'public');
    }

    $class = finProtectorPolicyFile($tree, 'Policies\\RolePolicy', $body);

    Gate::policy($role, $class);
    finProtectorNewProcess($tree);

    return $class;
}

// ---- no policy ------------------------------------------------------------------------------------------------------

it('says of an app model with no policy that its resource is open, and names the command that writes one', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model);

    $found = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::NoPolicy, $model);

    expect($found->text)->toBe('no policy, so it is open to every panel user')
        ->and($found->wayOut)->toBe('php artisan fin-protector:generate Post')
        ->and($found->model)->toBe($model)
        ->and([$found->file, $found->guard, $found->method, $found->roles])->toBe([null, null, null, null]);
});

it('prints the full class name where the short one stands for two models', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $other = $tree->model('Models\\Blog\\Post');
    $tree->resource($post);
    $tree->resource($other);

    $found = finProtectorPolicyFound();

    expect(finProtectorPolicyOne($found, CheckType::NoPolicy, $post)->wayOut)->toBe("php artisan fin-protector:generate {$post}")
        ->and(finProtectorPolicyOne($found, CheckType::NoPolicy, $other)->wayOut)->toBe("php artisan fin-protector:generate {$other}");
});

it('says of a package\'s model with no policy what the console does not see, and offers to accept the finding', function (): void {
    $tree = HostTree::make();
    $model = finProtectorPolicyPackageModel($tree);
    $tree->resource($model);

    $found = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::NoPolicy, $model);

    expect($found->text)->toBe('no policy ('.FIN_PROTECTOR_CONSOLE.'), so it is open to every panel user')
        ->and($found->wayOut)->toBe('php artisan fin-protector:generate Media, or accept the finding');
});

it('says of a resource that declares no ability that none is declared, and does not name the command, which has nothing to write', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    finProtectorPolicySilent($tree, $model);

    $found = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::NoPolicy, $model);

    expect($found->text)->toBe('no policy and no ability declared, so it is open to every panel user')
        ->and($found->wayOut)->toBe('declare an ability, or accept the finding');
});

it('does not say that no ability is declared where each declared one was refused a method: it names them, and each has a line of its own', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    finProtectorPolicyRefused($tree, $model);

    $found = finProtectorPolicyFound();
    $line = finProtectorPolicyOne($found, CheckType::NoPolicy, $model);

    expect($line->text)->toBe('no policy, so it is open to every panel user')
        ->and($line->wayOut)->toBe('correct the abilities that get no policy method (viewAny, before), then run php artisan fin-protector:generate Post')
        ->and(finProtectorPolicyList(finProtectorPolicyOf($found, CheckType::NoMethod)))->toEqualCanonicalizing([
            ['no-method', $model.'::viewAny'],
            ['no-method', 'post.before'],
        ]);
});

it('names the old file of a model that looks moved, in the text and as the finding\'s file', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');
    $tree->resource($model);
    finProtectorPolicyFile($tree, 'Policies\\Archive\\PostPolicy', finProtectorMethods(['viewAny' => 'old.viewAny']));

    $found = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::NoPolicy, $model);

    expect($found->text)->toBe('no policy (app/Policies/Archive/PostPolicy.php looks like this model\'s policy from before a move), so it is open to every panel user')
        ->and($found->file)->toBe('app/Policies/Archive/PostPolicy.php')
        ->and($found->wayOut)->toBe('php artisan fin-protector:generate Post');
});

it('names every old file that takes the model, with the planner\'s own way out', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');
    $tree->resource($model);

    foreach (['Archive', 'News'] as $folder) {
        finProtectorPolicyFile($tree, "Policies\\{$folder}\\PostPolicy", finProtectorMethods(['view' => 'old.view'], 'User $user, \\'.$model.' $record'));
    }

    $found = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::NoPolicy, $model);

    expect($found->text)->toBe('no policy (app/Policies/Archive/PostPolicy.php, app/Policies/News/PostPolicy.php each take this model, so none is registered), so it is open to every panel user')
        ->and($found->file)->toBe('app/Policies/Archive/PostPolicy.php')
        ->and($found->wayOut)->toBe('register the one you want with Gate::policy()')
        ->and(finProtectorPolicyNotes(CheckType::UnusedPolicyFile))->toBe([]);
});

it('says of a model a namesake\'s policy answers for which policy decides, and not that it is open or closed', function (): void {
    $tree = HostTree::make();
    $flat = $tree->model('Models\\Post');
    $nested = $tree->model('Models\\Blog\\Post');
    $tree->resource($nested);
    $root = $tree->root;
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $root.'Policies\\'.class_basename($class).'Policy');
    $policy = finProtectorPolicyFile($tree, 'Policies\\PostPolicy', finProtectorPolicyMethodText('viewAny', 'return true;'));

    $found = finProtectorPolicyFound();
    $line = finProtectorPolicyOne($found, CheckType::NoPolicy, $nested);

    expect($line->text)->toBe("no policy of its own: {$policy}, the policy of {$flat}, decides who gets in")
        ->and($line->text)->not->toContain('open to every panel user')->not->toContain('refused for everyone')
        ->and($line->wayOut)->toBe('php artisan fin-protector:generate Post')
        // Nothing is said of the other model's methods.
        ->and(finProtectorPolicyList($found))->toBe([['no-policy', $nested]]);
});

it('says another model where a namesake\'s policy names none', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model);

    $found = finProtectorPolicyFound([new PolicyPlan($model, PlanAction::Create, facts: new PolicyFacts(ownership: PolicyOwnership::Namesake, policy: 'App\\Rules'))]);

    expect(finProtectorPolicyOne($found, CheckType::NoPolicy, $model)->text)->toBe('no policy of its own: App\\Rules, the policy of another model, decides who gets in');
});

it('says nothing of the methods a plan names beside no policy of the model\'s own', function (?PolicyOwnership $ownership): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model);

    $facts = new PolicyFacts(ownership: $ownership, policy: 'App\\Rules', abilities: ['view' => ['post.view'], 'create' => ['post.create']], missing: ['view'], notPublic: ['create']);
    $found = finProtectorPolicyFound([new PolicyPlan($model, PlanAction::Create, facts: $facts)]);

    expect(array_column(finProtectorPolicyList($found), 1))->toBe([$model]);
})->with(['none' => PolicyOwnership::None, 'a namesake\'s' => PolicyOwnership::Namesake, 'not known' => null]);

it('gives the plan\'s own reason where no policy can be written', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model, only: ['viewAny'], add: ['before']);

    // Something that is no policy stands at the policy's place.
    $tree->policy('Policies\\PostPolicy', "<?php\n\nreturn [];\n");

    $found = finProtectorPolicyFound();
    $line = finProtectorPolicyOne($found, CheckType::NoPolicy, $model);

    expect($line->text)->toBe('no policy, so it is open to every panel user')
        ->and($line->wayOut)->toBe("app/Policies/PostPolicy.php is there and holds no class {$tree->root}Policies\\PostPolicy")
        ->and(finProtectorPolicyOf($found, CheckType::NoMethod, 'post.before'))->toHaveCount(1);
});

it('says what the console does not see on every line of a package\'s model, once, and offers to accept it once', function (string $case): void {
    $tree = HostTree::make();
    $model = finProtectorPolicyPackageModel($tree);
    $expected = [];

    if ($case === 'no ability declared') {
        finProtectorPolicySilent($tree, $model);
        $expected = ['no policy and no ability declared ('.FIN_PROTECTOR_CONSOLE.'), so it is open to every panel user', 'declare an ability, or accept the finding'];
    }

    if ($case === 'every ability refused') {
        finProtectorPolicyRefused($tree, $model);
        $expected = ['no policy ('.FIN_PROTECTOR_CONSOLE.'), so it is open to every panel user', 'correct the abilities that get no policy method (viewAny, before), then run php artisan fin-protector:generate Media, or accept the finding'];
    }

    if ($case === 'an old file left behind') {
        $tree->resource($model);
        finProtectorPolicyFile($tree, 'Policies\\MediaPolicy', finProtectorMethods(['viewAny' => 'old.viewAny']));
        $expected = ['no policy (app/Policies/MediaPolicy.php looks like this model\'s policy from before a move; '.FIN_PROTECTOR_CONSOLE.'), so it is open to every panel user', 'php artisan fin-protector:generate Media, or accept the finding'];
    }

    if ($case === 'a namesake\'s policy') {
        $flat = $tree->model('Models\\Media');
        $tree->resource($model);
        $root = $tree->root;
        Gate::guessPolicyNamesUsing(static fn (string $class): string => $root.'Policies\\'.class_basename($class).'Policy');
        $policy = finProtectorPolicyFile($tree, 'Policies\\MediaPolicy', finProtectorPolicyMethodText('viewAny', 'return true;'));
        $expected = ["no policy of its own: {$policy}, the policy of {$flat}, decides who gets in (".FIN_PROTECTOR_CONSOLE.')', 'php artisan fin-protector:generate Media, or accept the finding'];
    }

    if ($case === 'two models that would write one file') {
        $tree->resource($model);
        $tree->resource(finProtectorPolicyPackageModel($tree, package: 'other/media', prefix: 'Other'));
        $expected = ['no policy ('.FIN_PROTECTOR_CONSOLE.'), so it is open to every panel user', '2 models would write app/Policies/Vendor/Media/MediaPolicy.php, or accept the finding'];
    }

    $found = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::NoPolicy, $model);

    expect([$found->text, $found->wayOut])->toBe($expected)
        ->and(substr_count($found->text, FIN_PROTECTOR_CONSOLE))->toBe(1)
        ->and(substr_count($found->wayOut, 'accept the finding'))->toBe(1)
        ->and($found->wayOut)->toEndWith(', or accept the finding')
        // The planner's own note, in its words.
        ->and(PolicyPlanner::isAboutTheConsole(FIN_PROTECTOR_CONSOLE))->toBeTrue();
})->with(['no ability declared', 'every ability refused', 'an old file left behind', 'a namesake\'s policy', 'two models that would write one file']);

it('says nothing of the console on the line of an app model', function (string $case): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $case === 'no ability declared' ? finProtectorPolicySilent($tree, $model) : finProtectorPolicyRefused($tree, $model);

    expect(finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::NoPolicy, $model)->text)->not->toContain('console');
})->with(['no ability declared', 'every ability refused']);

// ---- what follows from it -------------------------------------------------------------------------------------------

it('says that a missing policy refuses everyone on a strict panel, and names the panels where they differ', function (): void {
    $tree = HostTree::make();
    $strict = $tree->model('Models\\Post');
    $both = $tree->model('Models\\Page');
    $plain = $tree->model('Models\\Order');
    $tree->resource($strict, panel: 'counter');
    $tree->resource($both);
    $tree->resource($both, panel: 'counter');
    $tree->resource($plain);
    Filament::getPanel('counter')->strictAuthorization();
    FinProtector::forget();

    $found = finProtectorPolicyFound();

    expect(finProtectorPolicyOne($found, CheckType::NoPolicy, $strict)->text)->toBe('no policy, so it is refused for everyone')
        ->and(finProtectorPolicyOne($found, CheckType::NoPolicy, $both)->text)->toBe('no policy, so it is open to every panel user on desk and refused for everyone on counter')
        ->and(finProtectorPolicyOne($found, CheckType::NoPolicy, $plain)->text)->toBe('no policy, so it is open to every panel user');
});

it('asks of a missing method only the panels whose resource declares the ability', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model, only: ['viewAny']);
    $tree->resource($model, only: ['viewAny'], add: ['mark-paid'], panel: 'counter', as: 'Archive\\PostResource');
    Filament::getPanel('counter')->strictAuthorization();
    FinProtector::forget();
    finProtectorPolicyFile($tree, 'Policies\\PostPolicy', '');

    $found = finProtectorPolicyFound();
    $policy = $tree->root.'Policies\\PostPolicy';

    expect(array_column(finProtectorPolicyOf($found, CheckType::NoMethod), 'text'))->toEqualCanonicalizing([
        "{$policy} has no method for viewAny, so it is open to every panel user on desk and refused for everyone on counter",
        "{$policy} has no method for markPaid, so it is refused for everyone",
    ]);
});

it('says that a missing method refuses everyone on the package\'s own Roles screen', function (): void {
    $tree = HostTree::make();
    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy(false));
    FinProtector::forget();
    $role = app(PermissionRegistrar::class)->getRoleClass();
    $keys = finProtectorKeysOf($tree, RoleResource::class);
    $class = finProtectorPolicyOfRoles($tree, $role, $keys, without: ['delete']);

    $found = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::NoMethod, $keys['delete']);

    expect($found->text)->toBe("{$class} has no method for delete, so it is refused for everyone");
});

// ---- no method ------------------------------------------------------------------------------------------------------

it('names the command for a method the app\'s own policy lacks', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny'], add: ['publish']));
    $class = finProtectorPolicyFile($tree, 'Policies\\PostPolicy', finProtectorMethods(['viewAny' => $keys['viewAny']]));

    $found = finProtectorPolicyFound();
    $line = finProtectorPolicyOne($found, CheckType::NoMethod, $keys['publish']);

    expect($line->text)->toBe("{$class} has no method for publish, so it is open to every panel user")
        ->and($line->wayOut)->toBe('php artisan fin-protector:generate Post')
        ->and([$line->file, $line->model, $line->method])->toBe(['app/Policies/PostPolicy.php', $model, 'publish'])
        ->and(finProtectorPolicyList($found))->toBe([['no-method', $keys['publish']]]);
});

it('does not name the command for a method a package\'s policy lacks, but what the app can do', function (): void {
    $tree = HostTree::make();
    $model = finProtectorPolicyPackageModel($tree);
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny'], add: ['publish']));
    $class = finProtectorPolicyOfPackage($tree, $model, finProtectorMethods(['viewAny' => $keys['viewAny']]));

    $line = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::NoMethod, $keys['publish']);

    expect($line->text)->toStartWith("{$class} has no method for publish")
        ->and($line->wayOut)->toBe('stop declaring the ability (except, or the add list of its overrides entry), register a policy of your own for the model, or accept the finding')
        ->and($line->wayOut)->not->toContain('generate')
        ->and($line->file)->toBe('vendor/acme/media/src/Policies/MediaPolicy.php');
});

it('says why an ability gets no method, under its one key or under the model and its name, with the declaration as the way out', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model, only: ['viewAny'], add: ['before', 'audit', 'export'], keys: ['audit' => '123', 'export' => 'desk.export']);
    $tree->resource($model, only: ['viewAny'], add: ['export'], panel: 'counter', as: 'Archive\\PostResource', keys: ['export' => 'counter.export', 'viewAny' => 'post.viewAny']);

    $found = finProtectorPolicyFound();
    $open = ', so it is open to every panel user';
    $audit = finProtectorPolicyOne($found, CheckType::NoMethod, $model.'::audit');
    $export = finProtectorPolicyOne($found, CheckType::NoMethod, $model.'::export');
    $before = finProtectorPolicyOne($found, CheckType::NoMethod, 'post.before');

    expect($audit->text)->toBe('audit has no key and gets no policy method'.$open)
        ->and($audit->wayOut)->toBe('pin a key for it with keys: on the attribute or under overrides in config/fin-protector.php')
        ->and($export->text)->toBe('export has 2 keys (desk.export, counter.export) and gets no policy method'.$open)
        ->and($export->wayOut)->toBe('pin one key for it on every resource of the model, with keys: on the attribute or under overrides in config/fin-protector.php')
        ->and($before->text)->toBe('before cannot be a method\'s name and gets no policy method'.$open)
        ->and($before->wayOut)->toBe('rename the ability')
        ->and([$before->model, $before->method])->toBe([$model, 'before']);
});

// ---- a method that is there ------------------------------------------------------------------------------------------

it('says of a method that is not public that it refuses everyone, and names the file to mend', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny']));
    $class = finProtectorPolicyFile($tree, 'Policies\\PostPolicy', finProtectorMethods($keys, visibility: 'protected'));

    $found = finProtectorPolicyFound();
    $line = finProtectorPolicyOne($found, CheckType::PolicyMethodNotPublic, $keys['viewAny']);

    expect($line->text)->toBe("{$class}::viewAny() is not public, so Laravel does not call it and it is refused for everyone")
        ->and($line->wayOut)->toBe('make the method public in app/Policies/PostPolicy.php')
        ->and($found)->toHaveCount(1);
});

it('names the edit for a stale key: the two keys and the file', function (bool $besideARule): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view', 'create']));
    $class = finProtectorPolicyFile($tree, 'Policies\\PostPolicy', finProtectorPolicyMethodText('viewAny', "return \$user->can('view_any_post');")
        .finProtectorPolicyMethodText('view', $besideARule ? 'return $user->exists;' : "return \$user->can('view_post');")
        .finProtectorPolicyMethodText('create', "return \$user->can('{$keys['create']}');"));

    $found = finProtectorPolicyFound();
    $line = finProtectorPolicyOne($found, CheckType::StaleKey, $keys['viewAny'], CheckLevel::Warning);

    expect($line->text)->toBe("{$class}::viewAny() checks view_any_post, and the editor shows {$keys['viewAny']}")
        ->and($line->wayOut)->toBe("change view_any_post to {$keys['viewAny']} in app/Policies/PostPolicy.php")
        // A rule of the developer's own is no error and no warning.
        ->and(finProtectorPolicyList($found))->toEqualCanonicalizing($besideARule
            ? [['stale-key', $keys['viewAny']]]
            : [['stale-key', $keys['viewAny']], ['stale-key', $keys['view']]]);
})->with(['every method is one check' => [false], 'beside a rule of the developer\'s own' => [true]]);

it('names the edit for a stale key where a forced run would take a rule out of :dataset, and the edit settles it', function (string $method, string $line, string $visibility): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view', 'create']));
    $methods = [
        'viewAny' => finProtectorPolicyMethodText('viewAny', "return \$user->can('view_any_post');"),
        'view' => finProtectorPolicyMethodText('view', "return \$user->can('{$keys['view']}');"),
        'create' => finProtectorPolicyMethodText('create', "return \$user->can('{$keys['create']}');"),
    ];
    $methods[$method] = finProtectorPolicyMethodText($method, str_replace('<key>', $keys[$method], $line), $visibility);
    finProtectorPolicyFile($tree, 'Policies\\PostPolicy', implode('', $methods));
    $file = $tree->path('app/Policies/PostPolicy.php');

    // What the line spares: a forced run would replace the method with the rule.
    expect(app(PolicyPlanner::class)->plan(null, [$model])[0]->replace)->toHaveKey($method);

    $stale = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::StaleKey, $keys['viewAny'], CheckLevel::Warning);

    expect($stale->wayOut)->toBe("change view_any_post to {$keys['viewAny']} in app/Policies/PostPolicy.php");

    // The edit the line names, made as it says.
    file_put_contents($file, str_replace('view_any_post', $keys['viewAny'], (string) file_get_contents($file)));
    finProtectorNewProcess($tree);

    expect(finProtectorPolicyOf(finProtectorPolicyFound(), CheckType::StaleKey))->toBe([])
        ->and(file_get_contents($file))->toContain(rtrim($methods[$method]));
})->with([
    'a method that names its key too' => ['view', "return \$user->can('<key>') && \$user->id === 1;", 'public'],
    'the method for another ability' => ['create', "return \$user->can('<key>') && \$user->id === 1;", 'public'],
    'a method with a statement before the check' => ['view', "if (\$user->id !== 1) {\n            return false;\n        }\n\n        return \$user->can('<key>');", 'public'],
    'a method that is not public' => ['view', "return \$user->can('<key>') && \$user->id === 1;", 'protected'],
]);

it('names the edit for a stale key in a method that overrides its parent\'s, and in the one beside it', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view']));
    finProtectorPolicyFile($tree, 'Policies\\BasePolicy', finProtectorPolicyMethodText('viewAny', 'return false;'));
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        finProtectorPolicyMethodText('viewAny', "return \$user->can('view_any_post');").finProtectorPolicyMethodText('view', "return \$user->can('view_post');"),
        [User::class],
        'extends BasePolicy',
    ));

    $found = finProtectorPolicyFound();

    expect(finProtectorPolicyOne($found, CheckType::StaleKey, $keys['viewAny'], CheckLevel::Warning)->wayOut)->toBe("change view_any_post to {$keys['viewAny']} in app/Policies/PostPolicy.php")
        ->and(finProtectorPolicyOne($found, CheckType::StaleKey, $keys['view'], CheckLevel::Warning)->wayOut)->toBe("change view_post to {$keys['view']} in app/Policies/PostPolicy.php");
});

it('offers to pin the key a package\'s policy checks, and names neither --force nor a file to edit', function (): void {
    $tree = HostTree::make();
    $model = finProtectorPolicyPackageModel($tree);
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny']));
    finProtectorPolicyOfPackage($tree, $model, finProtectorMethods(['viewAny' => 'view_any_media']));

    $line = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::StaleKey, $keys['viewAny'], CheckLevel::Warning);

    expect($line->wayOut)->toBe('pin view_any_media as the ability\'s key with keys: on the attribute or under overrides in config/fin-protector.php, or accept the finding')
        ->and($line->wayOut)->not->toContain('--force')->not->toContain('vendor');
});

it('warns of a method that answers yes to everyone, with a way out by whose policy it is', function (bool $inAPackage): void {
    $tree = HostTree::make();
    $model = $inAPackage ? finProtectorPolicyPackageModel($tree) : $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny']));
    $body = finProtectorPolicyMethodText('viewAny', 'return true;');
    $class = $inAPackage ? finProtectorPolicyOfPackage($tree, $model, $body) : finProtectorPolicyFile($tree, 'Policies\\PostPolicy', $body);

    $line = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::AnswersYes, $keys['viewAny'], CheckLevel::Warning);

    expect($line->text)->toBe("{$class}::viewAny() answers yes to everyone and does not check {$keys['viewAny']}")
        ->and($line->wayOut)->toBe($inAPackage
            ? 'register a policy of your own for the model, or accept the finding'
            : 'check the key in the method, or accept the finding');
})->with(['the app\'s own' => [false], 'a package\'s' => [true]]);

it('notes a method with a rule of the developer\'s own and a before() method, and lets neither change the exit code', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view']));
    $class = finProtectorPolicyFile($tree, 'Policies\\PostPolicy', finProtectorPolicyMethodText('before', 'return null;')
        .finProtectorPolicyMethodText('viewAny', "return \$user->can('{$keys['viewAny']}');")
        .finProtectorPolicyMethodText('view', 'return $user->exists;'));
    finProtectorRowsInPlace();
    finProtectorNewProcess($tree);

    $result = app(Checker::class)->result();
    $notes = finProtectorPolicyOf($result->findings, CheckType::CustomRule);

    expect(array_map(static fn (CheckFinding $note): array => [$note->subject, $note->text, $note->method, $note->file, $note->model, $note->wayOut], $notes))->toBe([
        [$class.'::before', 'may answer before any method', 'before', 'app/Policies/PostPolicy.php', $model, ''],
        [$class.'::view', "does not check {$keys['view']}", 'view', 'app/Policies/PostPolicy.php', $model, ''],
    ])
        // Three kinds of note: the policy's own rules, the keys no role holds, and the test base's panels, which ask for no access permission.
        ->and([$result->errors(), $result->warnings(), $result->notes()])->toBe([0, 0, 3])
        ->and([$result->exitCode(false), $result->exitCode(true)])->toBe([0, 0]);
});

// ---- a policy that cannot be asked -----------------------------------------------------------------------------------

it('says of a policy whose constructor throws that it could not be made, once: no class that failed, no missing policy and no unused file beside it', function (bool $registered): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model);
    $class = finProtectorPolicyFile($tree, 'Policies\\PostPolicy', "    public function __construct()\n    {\n        throw new \\RuntimeException(\"the ledger\\n is closed.\");\n    }\n");

    if ($registered) {
        Gate::policy($model, $class);
    }

    finProtectorRowsInPlace();
    finProtectorNewProcess($tree);

    $found = finProtectorPolicyFound();

    expect(finProtectorPolicyList($found))->toBe([['policy-not-made', $model]])
        ->and($found[0]->level())->toBe(CheckLevel::Error)
        ->and($found[0]->text)->toBe('its policy could not be made: the ledger is closed')
        ->and($found[0]->wayOut)->toBe('mend the policy the message names')
        ->and(finProtectorPolicyNotes(CheckType::UnusedPolicyFile))->toBe([]);
})->with(['registered in the Gate' => [true], 'found by Laravel\'s own rule' => [false]]);

it('names the file to mend where a policy does not parse: PHP\'s message does not say which file it is about', function (string $broken, bool $registered): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model);
    $class = finProtectorPolicyFile($tree, 'Policies\\PostPolicy', finProtectorPolicyMethodText('viewAny', 'return true;'));
    $file = $tree->path('app/Policies/PostPolicy.php');

    if ($broken === 'app/Policies/BasePolicy.php') {
        file_put_contents($file, str_replace('class PostPolicy', 'class PostPolicy extends BasePolicy', (string) file_get_contents($file)));
        finProtectorPolicyFile($tree, 'Policies\\BasePolicy', "    public function before(): bool oops\n    {\n        return true;\n    }\n");
    } else {
        file_put_contents($file, str_replace('return true;', 'return true oops;', (string) file_get_contents($file)));
    }

    if ($registered) {
        Gate::policy($model, $class);
    }

    finProtectorRowsInPlace();
    finProtectorNewProcess($tree);

    $line = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::PolicyNotMade, $model, CheckLevel::Error);

    expect($line->text)->toStartWith('its policy could not be made: syntax error, unexpected identifier "oops"')
        ->and($line->file)->toBe($broken)
        ->and($line->wayOut)->toBe("mend {$broken}");
})->with([
    'the policy, registered in the Gate' => ['app/Policies/PostPolicy.php', true],
    'the policy, found by Laravel\'s own rule' => ['app/Policies/PostPolicy.php', false],
    'the class it extends' => ['app/Policies/BasePolicy.php', false],
]);

it('names the policy and its file where the plan knows them', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model);

    $found = finProtectorPolicyFound([new PolicyPlan($model, PlanAction::Skip, facts: new PolicyFacts(policy: 'App\\PostRules', policyFile: $tree->path('app/PostRules.php'), notMade: 'boom'))]);
    $line = finProtectorPolicyOne($found, CheckType::PolicyNotMade, $model);

    expect([$line->text, $line->wayOut, $line->file])->toBe(['its policy App\\PostRules could not be made: boom', 'mend app/PostRules.php', 'app/PostRules.php']);
});

it('says of a policy that answers and could not be read that its methods were not checked, with the plan\'s reason', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model);
    $class = finProtectorPolicyFile($tree, 'Policies\\PostPolicy', finProtectorPolicyMethodText('viewAny', 'return true;').finProtectorPolicyMethodText('before', 'return null;'));

    expect(class_exists($class))->toBeTrue();

    unlink($tree->path('app/Policies/PostPolicy.php'));

    $found = finProtectorPolicyFound();
    $line = finProtectorPolicyOne($found, CheckType::NotChecked, $model, CheckLevel::Warning);

    expect($line->text)->toBe("{$class} answers for it and could not be read, so its methods were not checked")
        ->and($line->wayOut)->toBe("the file of {$class} cannot be read")
        ->and($found)->toHaveCount(1)
        ->and(finProtectorPolicyNotes(CheckType::CustomRule))->toBe([]);
});

it('does not let a model pass in silence that could not be planned', function (PolicyPlan $plan, string $text, string $wayOut): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model);

    $line = finProtectorPolicyOne(finProtectorPolicyFound([$plan->with(model: $model)]), CheckType::NotChecked, $model, CheckLevel::Warning);

    expect([$line->text, $line->wayOut])->toBe([$text, $wayOut]);
})->with([
    'with a reason' => [
        fn () => new PolicyPlan('Post', PlanAction::Skip, refused: ['could not be planned: no'], facts: new PolicyFacts),
        'the model could not be planned, so nothing of it was checked',
        'could not be planned: no',
    ],
    'with none' => [
        fn () => new PolicyPlan('Post', PlanAction::Skip, facts: new PolicyFacts),
        'the model could not be planned, so nothing of it was checked',
        'run php artisan fin-protector:generate --dry-run to see why',
    ],
    'where no policy is known' => [
        fn () => new PolicyPlan('Post', PlanAction::Skip, facts: new PolicyFacts(notRead: 'the gate is shut')),
        'its policy could not be planned, so nothing of it was checked',
        'the gate is shut',
    ],
]);

// ---- the role model --------------------------------------------------------------------------------------------------

it('finds nothing about the role model under the shipped role policy, or under a policy of the host\'s that lacks nothing and checks its keys', function (string $case): void {
    $tree = HostTree::make();
    [$role, $keys] = finProtectorPolicyRoles($tree);

    match ($case) {
        'the shipped policy' => null,
        'the shipped policy, registered by a booted panel' => Gate::policy($role, RolePolicy::class),
        'the host\'s own' => finProtectorPolicyOfRoles($tree, $role, $keys),
    };

    finProtectorRowsInPlace();
    finProtectorNewProcess($tree);

    $result = app(Checker::class)->result();

    expect(finProtectorPolicyFound())->toBe([])
        ->and([$result->errors(), $result->warnings()])->toBe([0, 0]);
})->with(['the shipped policy', 'the shipped policy, registered by a booted panel', 'the host\'s own']);

it('finds the one method the host\'s own role policy lacks, with an edit by hand as the way out', function (): void {
    $tree = HostTree::make();
    [$role, $keys] = finProtectorPolicyRoles($tree);
    $class = finProtectorPolicyOfRoles($tree, $role, $keys, without: ['delete']);

    $found = finProtectorPolicyFound();

    expect(finProtectorPolicyList($found))->toBe([['no-method', $keys['delete']]])
        ->and($found[0]->text)->toBe("{$class} has no method for delete, so it is refused for everyone")
        ->and($found[0]->wayOut)->toBe("add the method to {$class}, or accept the finding");
});

it('finds one thing about a role policy of the host\'s that is gone or cannot be made', function (string $case): void {
    $tree = HostTree::make();
    [$role] = finProtectorPolicyRoles($tree);
    $class = $tree->root.'Policies\\RolePolicy';

    if ($case === 'policy-not-made') {
        finProtectorPolicyFile($tree, 'Policies\\RolePolicy', "    public function __construct()\n    {\n        throw new \\RuntimeException('no roles today');\n    }\n");
    }

    Gate::policy($role, $class);
    finProtectorNewProcess($tree);

    $found = finProtectorPolicyFound();

    expect(finProtectorPolicyList($found))->toBe([[$case, $role]])
        ->and($found[0]->level())->toBe(CheckLevel::Error)
        ->and($found[0]->text)->toContain($case === 'policy-not-made' ? 'no roles today' : $class)
        ->and($found[0]->wayOut)->not->toContain('generate');
})->with(['policy-class-gone', 'policy-not-made']);

it('names the file to mend where the host\'s own role policy does not parse', function (): void {
    $tree = HostTree::make();
    [$role] = finProtectorPolicyRoles($tree);
    Gate::policy($role, finProtectorPolicyFile($tree, 'Policies\\RolePolicy', finProtectorPolicyMethodText('viewAny', 'return true oops;')));
    finProtectorNewProcess($tree);

    $line = finProtectorPolicyOne(finProtectorPolicyFound(), CheckType::PolicyNotMade, $role, CheckLevel::Error);

    expect($line->file)->toBe('app/Policies/RolePolicy.php')
        ->and($line->wayOut)->toBe('mend app/Policies/RolePolicy.php');
});

it('finds what is wrong with the methods of the host\'s own role policy, and never names the command, which does not edit it', function (): void {
    $tree = HostTree::make();
    [$role, $keys] = finProtectorPolicyRoles($tree);
    [$yes, $private, $older, $own] = array_keys($keys);
    $lines = [$yes => 'return true;', $private => "private return \$user->can('{$keys[$private]}');", $older => "return \$user->can('old_role_key');", $own => 'return $user->exists;'];
    $class = finProtectorPolicyOfRoles($tree, $role, $keys, $lines);
    $edit = "change old_role_key to {$keys[$older]} in app/Policies/RolePolicy.php, or accept the finding";

    $found = finProtectorPolicyFound();

    expect(finProtectorPolicyList($found))->toEqualCanonicalizing([
        ['answers-yes', $keys[$yes]],
        ['policy-method-not-public', $keys[$private]],
        ['stale-key', $keys[$older]],
    ])
        ->and(finProtectorPolicyOf($found, CheckType::AnswersYes)[0]->wayOut)->toBe('check the key in the method, or accept the finding')
        ->and(finProtectorPolicyOf($found, CheckType::PolicyMethodNotPublic)[0]->wayOut)->toBe('make the method public in app/Policies/RolePolicy.php, or accept the finding')
        ->and(finProtectorPolicyOf($found, CheckType::PolicyMethodNotPublic)[0]->text)->toEndWith('refused for everyone')
        ->and(finProtectorPolicyOf($found, CheckType::StaleKey)[0]->wayOut)->toBe($edit)
        ->and(implode(' ', array_column($found, 'wayOut')))->not->toContain('generate')->not->toContain('--force')
        ->and(array_column(finProtectorPolicyNotes(CheckType::CustomRule), 'subject'))->toBe([$class.'::'.$own]);
});

it('keeps the edit as the way out of a stale key in the host\'s own role policy, whatever stands beside it', function (bool $besideAYes): void {
    $tree = HostTree::make();
    [$role, $keys] = finProtectorPolicyRoles($tree);
    [$yes, , $older] = array_keys($keys);
    finProtectorPolicyOfRoles($tree, $role, $keys, [$older => "return \$user->can('old_role_key');", ...($besideAYes ? [$yes => 'return true;'] : [])]);

    $found = finProtectorPolicyFound();

    expect($found)->toHaveCount($besideAYes ? 2 : 1)
        ->and(finProtectorPolicyOne($found, CheckType::StaleKey, $keys[$older], CheckLevel::Warning)->wayOut)
        ->toBe("change old_role_key to {$keys[$older]} in app/Policies/RolePolicy.php, or accept the finding");
})->with(['beside a method that answers yes' => [true], 'alone' => [false]]);

// ---- one finding per fact --------------------------------------------------------------------------------------------

it('finds an ability with no key once, as the method it gets none of', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $class = $tree->resource($model, only: ['viewAny', 'view'], keys: ['view' => '123']);
    finProtectorPolicyFile($tree, 'Policies\\PostPolicy', finProtectorMethods(['viewAny' => 'post.viewAny']));

    expect(finProtectorRegistryFindings($class))->toHaveCount(1)
        ->and(finProtectorPolicyList(finProtectorPolicyFound()))->toBe([['no-method', $model.'::view']]);
});

it('finds a model with no policy once, and keeps the line of an ability a run would not settle', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model, keys: ['view' => '123']);

    expect(finProtectorPolicyList(finProtectorPolicyFound()))->toEqualCanonicalizing([['no-policy', $model], ['no-method', $model.'::view']]);
});

it('names a moved model\'s old file once: on the model\'s line, or as an unused file where that line does not name it', function (string $case): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');
    $old = 'app/Policies/Archive/PostPolicy.php';

    match ($case) {
        'abilities declared' => $tree->resource($model),
        'no ability declared' => finProtectorPolicySilent($tree, $model),
        'every ability refused' => finProtectorPolicyRefused($tree, $model),
    };

    finProtectorPolicyFile($tree, 'Policies\\Archive\\PostPolicy', finProtectorMethods(['viewAny' => 'old.viewAny']));
    finProtectorNewProcess($tree);

    $result = app(Checker::class)->result()->findings;
    $line = finProtectorPolicyOne($result, CheckType::NoPolicy, $model);
    $unused = finProtectorPolicyOf($result, CheckType::UnusedPolicyFile);

    expect(str_contains($line->text, $old))->toBe($case === 'abilities declared')
        ->and($line->file)->toBe($case === 'abilities declared' ? $old : null)
        ->and(array_column($unused, 'subject'))->toBe($case === 'abilities declared' ? [] : [$old]);
})->with(['abilities declared', 'no ability declared', 'every ability refused']);

it('finds a resource whose model class does not exist once', function (): void {
    $tree = HostTree::make();
    $class = $tree->resource($tree->root.'Models\\Missing');

    $found = finProtectorPolicyFound();

    expect(finProtectorPolicyList($found))->toBe([['model-not-found', $class]])
        // The whole check adds the note on each of the test base's two panels, which ask for no access permission.
        ->and(array_values(finProtectorPolicyList(array_filter(app(Checker::class)->result()->findings, static fn (CheckFinding $finding): bool => ! $finding->type->needsRows()))))->toBe([['model-not-found', $class], ['panel-open', 'counter'], ['panel-open', 'desk']]);
});

it('makes one finding of two that are alike in type, subject, guard and text', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model);
    $plan = app(PolicyPlanner::class)->plan()[0];

    expect(finProtectorPolicyList(finProtectorPolicyFound([$plan, $plan])))->toBe([['no-policy', $model]]);
});

// ---- the forecast ----------------------------------------------------------------------------------------------------

/**
 * A host in the shape the forecast was made for: one package's policy that
 * lacks four declared methods and asks something of its own in seven,
 * another's that answers yes in eight and asks something of its own in one,
 * a policy file in force for no model, a resource left out by the config
 * whose model has no policy, and every row in place and held.
 *
 * @return array{0: HostTree, 1: string, 2: string} the tree, the resource left out, and its model
 */
function finProtectorPolicyForecast(): array
{
    $tree = HostTree::make();
    $journal = finProtectorPolicyPackageModel($tree, 'Journal');
    $chapter = finProtectorPolicyPackageModel($tree, 'Chapter');
    $draft = $tree->model('Models\\Draft');
    $standard = ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'];

    $tree->resource($journal, add: ['restore', 'restoreAny', 'forceDeleteAny', 'replicate', 'reorder']);
    $tree->resource($chapter, add: ['restore', 'forceDelete', 'replicate']);
    $excluded = $tree->resource($draft);

    finProtectorPolicyOfPackage($tree, $journal, implode('', array_map(
        static fn (string $name): string => finProtectorPolicyMethodText($name, 'return $user->exists;'),
        [...$standard, 'restore'],
    )));
    finProtectorPolicyOfPackage($tree, $chapter, implode('', array_map(
        static fn (string $name): string => finProtectorPolicyMethodText($name, $name === 'view' ? 'return $user->exists;' : 'return true;'),
        [...$standard, 'restore', 'forceDelete', 'replicate'],
    )));
    finProtectorPolicyFile($tree, 'Policies\\JournalPolicy', finProtectorMethods(['viewAny' => 'ViewAny:Journal']));

    config()->set('fin-protector.exclude', [$excluded]);
    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();

    $role = app(PermissionRegistrar::class)->getRoleClass();
    $role::query()->create(['name' => 'editor', 'guard_name' => 'web'])->permissions()->attach(DB::table('permissions')->pluck('id')->all());
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    finProtectorNewProcess($tree);

    return [$tree, $excluded, $draft];
}

it('gives the forecast for a tree of its shape: four errors, eight warnings and the notes', function (): void {
    [, $excluded, $draft] = finProtectorPolicyForecast();

    $result = app(Checker::class)->result();
    $kinds = array_count_values(array_map(static fn (CheckFinding $finding): string => $finding->type->value, $result->findings));
    ksort($kinds);

    expect($result)->toBeInstanceOf(CheckResult::class)
        ->and($kinds)->toBe(['answers-yes' => 8, 'custom-rule' => 8, 'no-method' => 4, 'panel-open' => 2, 'unused-policy-file' => 1])
        ->and([$result->errors(), $result->warnings(), $result->notes()])->toBe([4, 8, 3])
        ->and(implode(' ', array_column(finProtectorPolicyOf($result->findings, CheckType::NoMethod), 'wayOut')))->not->toContain('generate')
        ->and(array_column(finProtectorPolicyOf($result->findings, CheckType::UnusedPolicyFile), 'subject'))->toBe(['app/Policies/JournalPolicy.php'])
        ->and(array_intersect(array_column($result->findings, 'subject'), [$excluded, $draft]))->toBe([])
        ->and($result->skipped)->toBe([])
        ->and([$result->exitCode(false), $result->exitCode(true)])->toBe([1, 1]);
});

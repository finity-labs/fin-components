<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\MethodShape;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\PolicyOwnership;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\PolicyFacts;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Policies\RolePolicy;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

/**
 * What a plan knows as values, beside the sentences a run prints: whose
 * policy answers, where its file is, what the policy lacks, and what each
 * method that does not name its key does instead. A command that reports on
 * the policies reads these and never a sentence.
 *
 * The facts say what is there before the run. Every test builds a host's
 * project in a tree of its own, and finProtectorPlans() holds for each that
 * the planner changed nothing in it.
 */

/**
 * The facts of the one plan a run makes for a model. The model is not the
 * role model, and its facts say so.
 */
function finProtectorFactsFor(HostTree $tree, string $model): PolicyFacts
{
    $facts = finProtectorPlanFor($tree, $model)->facts;

    expect($facts)->toBeInstanceOf(PolicyFacts::class)
        ->and($facts->isRoleModel)->toBeFalse();

    return $facts;
}

/**
 * One method of a policy with the body line given, indented as a class body.
 */
function finProtectorFactsMethod(string $name, string $line, string $visibility = 'public', string $parameters = 'User $user'): string
{
    return "    {$visibility} function {$name}({$parameters})\n    {\n        {$line}\n    }\n\n";
}

/**
 * A method that does not name its key, as the facts hold it.
 *
 * @return array{key: string, shape: MethodShape, checks: string|null}
 */
function finProtectorFactsShape(string $key, MethodShape $shape, ?string $checks = null): array
{
    return ['key' => $key, 'shape' => $shape, 'checks' => $checks];
}

/**
 * Methods whose record is the model, which is how a policy file says whose
 * it is, as a class body.
 *
 * @param  array<string, string>  $keys
 */
function finProtectorFactsTaking(array $keys, string $model): string
{
    return finProtectorMethods($keys, 'User $user, \\'.$model.' $record');
}

/**
 * A tree with a model whose own policy has something of every kind to
 * report: a method that names its key, one with an older key, one that is
 * private, one that answers yes, one with a rule of the developer's own, one
 * that is missing, and a before() method.
 *
 * @return array{0: HostTree, 1: class-string, 2: string, 3: string, 4: array<string, string>} the tree, the model, the policy's class, its file, and the resource's keys
 */
function finProtectorFactsOfEveryKind(): array
{
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model));
    $class = $tree->root.'Policies\\PostPolicy';

    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $class,
        finProtectorFactsMethod('before', 'return null;')
            .finProtectorFactsMethod('viewAny', "return \$user->can('{$keys['viewAny']}');")
            .finProtectorFactsMethod('view', "return \$user->can('view_post');")
            .finProtectorFactsMethod('create', "return \$user->can('{$keys['create']}');", 'private')
            .finProtectorFactsMethod('update', 'return true;')
            .finProtectorFactsMethod('delete', "return \$user->can('delete_post') && \$user->exists;"),
        [User::class],
    ));

    return [$tree, $model, $class, $file, $keys];
}

/**
 * The role model, with the role screen on the desk panel and the option that
 * registers the shipped role policy on, and the role resource's keys.
 *
 * @return array{0: string, 1: array<string, string>}
 */
function finProtectorFactsRole(HostTree $tree): array
{
    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy());

    app(PermissionRegistry::class)->forget();

    return [app(PermissionRegistrar::class)->getRoleClass(), finProtectorKeysOf($tree, RoleResource::class)];
}

it('says of a model with no policy that none answers, and holds each declared method with its key', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->facts)->toEqual(new PolicyFacts(
        ownership: PolicyOwnership::None,
        abilities: array_map(static fn (string $key): array => [$key], $keys),
    ))
        ->and($plan->action)->toBe(PlanAction::Create)
        ->and($plan->facts->policy)->toBeNull()
        ->and($plan->facts->policyFile)->toBeNull()
        ->and($plan->facts->editable)->toBeFalse()
        ->and($plan->facts->missing)->toBe([])
        ->and($plan->facts->staysOpen)->toBeFalse()
        ->and(array_keys($plan->facts->abilities))->toBe(array_keys($plan->add));
});

it('says that a resource stays open only where no ability is declared, not where the only one can get no method', function (): void {
    $tree = HostTree::make();
    $silent = $tree->model('Models\\Silent');
    $refused = $tree->model('Models\\Refused');
    $resource = $tree->root.'Filament\\Resources\\SilentResource';

    $tree->policy($resource, "<?php\n\nnamespace {$tree->root}Filament\\Resources;\n\n"
        ."use Filament\\Resources\\Resource;\nuse FinityLabs\\FinProtector\\Attributes\\Permissions;\n\n"
        ."#[Permissions(except: ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])]\n"
        ."class SilentResource extends Resource\n{\n    protected static ?string \$model = \\{$silent}::class;\n}\n");

    Filament::getPanel('desk')->resources([$resource]);

    $tree->resource($refused, only: ['viewAny'], keys: ['viewAny' => '123']);

    $open = finProtectorFactsFor($tree, $silent);
    $closed = finProtectorFactsFor($tree, $refused);

    expect($open)->toEqual(new PolicyFacts(ownership: PolicyOwnership::None, staysOpen: true))
        ->and($closed->staysOpen)->toBeFalse()
        ->and($closed->ownership)->toBe(PolicyOwnership::None)
        ->and($closed->noMethod)->toBe(['viewAny' => 'no-key'])
        ->and($closed->abilities)->toBe(['viewAny' => []]);
});

it('says of the model\'s own complete policy whose it is and where, that a run may add to it, and nothing else', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model));
    $class = $tree->root.'Policies\\PostPolicy';
    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($class, finProtectorMethods($keys), [User::class]));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->facts)->toEqual(new PolicyFacts(
            ownership: PolicyOwnership::Own,
            policy: $class,
            policyFile: $file,
            editable: true,
            abilities: array_map(static fn (string $key): array => [$key], $keys),
        ))
        ->and($file)->toBe($tree->path('app/Policies/PostPolicy.php'));
});

it('says what the model\'s own policy lacks, what Laravel cannot call, and what each method that does not name its key does instead', function (): void {
    [$tree, $model, $class, $file, $keys] = finProtectorFactsOfEveryKind();

    expect(finProtectorFactsFor($tree, $model))->toEqual(new PolicyFacts(
        ownership: PolicyOwnership::Own,
        policy: $class,
        policyFile: $file,
        editable: true,
        abilities: array_map(static fn (string $key): array => [$key], $keys),
        missing: ['deleteAny'],
        notPublic: ['create'],
        notNaming: [
            'view' => finProtectorFactsShape($keys['view'], MethodShape::OneCheck, 'view_post'),
            'update' => finProtectorFactsShape($keys['update'], MethodShape::Yes),
            'delete' => finProtectorFactsShape($keys['delete'], MethodShape::Other),
        ],
        hasBefore: true,
    ));
});

it('carries the facts of an ordinary run in a forced one: they say what is there before the run', function (): void {
    [$tree, $model] = finProtectorFactsOfEveryKind();

    $ordinary = finProtectorPlanFor($tree, $model);
    $hash = $tree->hash();
    $forced = app(PolicyPlanner::class)->plan(null, [$model])[0];

    expect($tree->hash())->toBe($hash)
        ->and($forced->facts)->toBeInstanceOf(PolicyFacts::class)
        ->and($forced->facts)->toEqual($ordinary->facts)
        ->and(array_keys($forced->facts->notNaming))->toBe(['view', 'update', 'delete'])
        ->and($ordinary->replace)->toBe([])
        ->and($forced->action)->toBe(PlanAction::Replace)
        ->and(array_keys($forced->replace))->toBe(['viewAny', 'view', 'create', 'update', 'delete']);
});

it('says why an ability can get no method, and holds its keys under its own name', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource(
        $model,
        only: ['viewAny'],
        add: ['before', '__x', 'publish', 'Publish', 'audit', 'export', 'mark-paid'],
        keys: ['audit' => '123', 'export' => 'desk.export'],
    );

    $tree->resource($model, only: ['viewAny'], add: ['export'], panel: 'counter', as: 'Archive\\PostResource', keys: ['export' => 'counter.export']);

    $keys = finProtectorKeysOf($tree, $resource);
    $facts = finProtectorFactsFor($tree, $model);

    expect($facts->noMethod)->toEqual([
        'before' => 'no-method-name',
        '__x' => 'no-method-name',
        'publish' => 'no-method-name',
        'Publish' => 'no-method-name',
        'audit' => 'no-key',
        'export' => 'several-keys',
    ])
        ->and($facts->abilities)->toEqual([
            'viewAny' => [$keys['viewAny']],
            'before' => [$keys['before']],
            '__x' => [$keys['__x']],
            'publish' => [$keys['publish']],
            'Publish' => [$keys['Publish']],
            'audit' => [],
            'export' => ['desk.export', 'counter.export'],
            'markPaid' => [$keys['mark-paid']],
        ]);
});

it('reads a package\'s policy for its shapes and writes nothing there', function (): void {
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view', 'create', 'update', 'delete']));
    $namespace = "Acme{$tree->id}\\Media\\Policies\\";
    $policy = $namespace.'MediaPolicy';

    // The trait's method answers yes, in a file of its own.
    $tree->file('vendor/acme/media/src/Policies/Deletes.php', str_replace('class Deletes', 'trait Deletes', finProtectorPolicyCode($namespace.'Deletes', finProtectorFactsMethod('delete', 'return true;'), [User::class])));

    $file = $tree->file('vendor/acme/media/src/Policies/MediaPolicy.php', finProtectorPolicyCode(
        $policy,
        "    use Deletes;\n\n"
            .finProtectorFactsMethod('viewAny', "return \$user->can('{$keys['viewAny']}');")
            .finProtectorFactsMethod('view', 'return true;')
            .finProtectorFactsMethod('create', "return \$user->can('create_media');")
            .finProtectorFactsMethod('update', 'return $user->exists;'),
        [User::class],
    ));

    Gate::policy($model, $policy);

    touch($file, 1_600_000_000);

    $hash = $tree->hash();
    $bytes = file_get_contents($file);
    $statements = [];

    DB::listen(static function ($query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    $facts = finProtectorFactsFor($tree, $model);

    clearstatcache();

    expect($facts->ownership)->toBe(PolicyOwnership::Own)
        ->and($facts->policy)->toBe($policy)
        ->and($facts->policyFile)->toBe($tree->path('vendor/acme/media/src/Policies/MediaPolicy.php'))
        ->and($facts->editable)->toBeFalse()
        ->and($facts->missing)->toBe([])
        ->and($facts->notNaming)->toEqual([
            'view' => finProtectorFactsShape($keys['view'], MethodShape::Yes),
            'create' => finProtectorFactsShape($keys['create'], MethodShape::OneCheck, 'create_media'),
            'update' => finProtectorFactsShape($keys['update'], MethodShape::Other),
            'delete' => finProtectorFactsShape($keys['delete'], MethodShape::Other),
        ])
        ->and($tree->hash())->toBe($hash)
        ->and(file_get_contents($file))->toBe($bytes)
        ->and(filemtime($file))->toBe(1_600_000_000)
        ->and($statements)->toBe([]);
});

it('takes every method for anything else where a package\'s policy is loaded and its file is gone, and throws nothing', function (): void {
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['view', 'create']));
    $policy = "Acme{$tree->id}\\Media\\Policies\\MediaPolicy";

    $file = $tree->file('vendor/acme/media/src/Policies/MediaPolicy.php', finProtectorPolicyCode(
        $policy,
        finProtectorFactsMethod('view', 'return true;').finProtectorFactsMethod('create', "return \$user->can('create_media');"),
        [User::class],
    ));

    Gate::policy($model, $policy);

    expect(class_exists($policy))->toBeTrue();

    unlink($file);

    $facts = finProtectorFactsFor($tree, $model);

    expect($facts->policy)->toBe($policy)
        ->and($facts->policyFile)->toBeNull()
        ->and($facts->editable)->toBeFalse()
        ->and($facts->notNaming)->toEqual([
            'view' => finProtectorFactsShape($keys['view'], MethodShape::Other),
            'create' => finProtectorFactsShape($keys['create'], MethodShape::Other),
        ]);
});

it('reads the shapes of a parent\'s policy and of one that answers for two models, and may edit neither', function (string $case): void {
    $tree = HostTree::make();
    $first = $tree->model('Models\\Invoice');
    $second = $case === 'parent' ? $tree->model('Models\\Special\\Draft', extends: $first) : $tree->model('Models\\Receipt');
    $keys = finProtectorKeysOf($tree, $tree->resource($second, only: ['viewAny', 'view', 'create']));
    $rules = $tree->root.'Access\\LedgerRules';

    $file = $tree->policy('Access\\LedgerRules', finProtectorPolicyCode(
        $rules,
        finProtectorFactsMethod('viewAny', "return \$user->can('ledger.any');").finProtectorFactsMethod('view', 'return true;'),
        [User::class],
    ));

    Gate::policy($first, $rules);

    if ($case === 'shared') {
        Gate::policy($second, $rules);
    }

    $facts = finProtectorFactsFor($tree, $second);

    expect($facts->ownership)->toBe($case === 'parent' ? PolicyOwnership::Parent : PolicyOwnership::Shared)
        ->and($facts->policy)->toBe($rules)
        ->and($facts->policyFile)->toBe($file)
        ->and($facts->editable)->toBeFalse()
        ->and($facts->missing)->toBe(['create'])
        ->and($facts->notNaming)->toEqual([
            'viewAny' => finProtectorFactsShape($keys['viewAny'], MethodShape::OneCheck, 'ledger.any'),
            'view' => finProtectorFactsShape($keys['view'], MethodShape::Yes),
        ]);
})->with(['parent', 'shared']);

it('names the other model where a namesake\'s policy answers, on a new policy\'s plan and on the plan of one that is written and not in force', function (): void {
    $tree = HostTree::make();
    $flat = $tree->model('Models\\Post');
    $nested = $tree->model('Models\\Blog\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($nested, only: ['viewAny', 'view', 'update']));
    $root = $tree->root;

    // A guess of the host's own that only knows flat policies.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $root.'Policies\\'.class_basename($class).'Policy');

    $policy = $root.'Policies\\PostPolicy';
    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($policy, finProtectorFactsMethod('viewAny', 'return true;'), [User::class]));

    $created = finProtectorPlanFor($tree, $nested);

    // The namesake's policy is another model's: nothing is said of its methods.
    expect($created->action)->toBe(PlanAction::Create)
        ->and($created->facts)->toEqual(new PolicyFacts(
            ownership: PolicyOwnership::Namesake,
            policy: $policy,
            policyFile: $file,
            abilities: array_map(static fn (string $key): array => [$key], $keys),
            namesake: $flat,
        ));

    $tree->policy('Policies\\Blog\\PostPolicy', finProtectorPolicyCode(
        $root.'Policies\\Blog\\PostPolicy',
        finProtectorFactsMethod('viewAny', "return \$user->can('{$keys['viewAny']}');").finProtectorFactsMethod('view', "return \$user->can('view_post');"),
        [User::class],
    ));

    finProtectorNewProcess($tree);

    $written = finProtectorPlanFor($tree, $nested);

    // The class that answers is still the namesake's. The methods are those of the file at the target.
    expect($written->notInForce)->toBeString()
        ->and($written->policy)->toBe($root.'Policies\\Blog\\PostPolicy')
        ->and($written->facts)->toEqual(new PolicyFacts(
            ownership: PolicyOwnership::Namesake,
            policy: $policy,
            policyFile: $file,
            editable: true,
            abilities: array_map(static fn (string $key): array => [$key], $keys),
            missing: ['update'],
            notNaming: ['view' => finProtectorFactsShape($keys['view'], MethodShape::OneCheck, 'view_post')],
            namesake: $flat,
        ));
});

it('reads a written policy that is not in force: no policy answers, and the methods are the file\'s', function (): void {
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view', 'update']));
    $class = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';

    $tree->policy('Policies\\Vendor\\Media\\MediaPolicy', finProtectorPolicyCode(
        $class,
        finProtectorFactsMethod('viewAny', "return \$user->can('{$keys['viewAny']}');").finProtectorFactsMethod('view', 'return true;'),
        [User::class],
    ));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->notInForce)->toBeString()
        ->and($plan->facts?->ownership)->toBe(PolicyOwnership::None)
        ->and($plan->facts->policy)->toBeNull()
        ->and($plan->facts->policyFile)->toBeNull()
        ->and($plan->facts->editable)->toBeTrue()
        ->and($plan->facts->missing)->toBe(['update'])
        ->and($plan->facts->notNaming)->toEqual(['view' => finProtectorFactsShape($keys['view'], MethodShape::Yes)])
        ->and($plan->facts->namesake)->toBeNull()
        ->and($plan->facts->notRead)->toBeNull()
        ->and(class_exists($class, false))->toBeFalse();
});

it('names the first old file of a moved model where none takes the model, and no other', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');

    $tree->resource($model);

    $file = $tree->policy('Policies\\Archive\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\Archive\\PostPolicy', finProtectorMethods(['viewAny' => 'old.viewAny']), [User::class]));
    $tree->policy('Policies\\News\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\News\\PostPolicy', finProtectorMethods(['viewAny' => 'old.viewAny']), [User::class]));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->facts?->movedFrom)->toBe([$file])
        ->and($plan->facts->ownership)->toBe(PolicyOwnership::None)
        ->and($plan->facts->editable)->toBeFalse()
        ->and($plan->action)->toBe(PlanAction::Create)
        ->and($plan->warnings)->toBe(['app/Policies/Archive/PostPolicy.php looks like this model\'s policy from before a move']);
});

it('names every old file that takes the model where more than one does, and none where one does: that file is the plan\'s own', function (): void {
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['view', 'update']));
    $file = $tree->policy('Policies\\MediaPolicy', finProtectorPolicyCode($tree->root.'Policies\\MediaPolicy', finProtectorFactsTaking(['view' => 'old.view'], $model), [User::class]));

    $one = finProtectorPlanFor($tree, $model);

    expect($one->facts?->movedFrom)->toBe([])
        ->and($one->file)->toBe($file)
        ->and($one->notInForce)->toBeString()
        ->and($one->facts->ownership)->toBe(PolicyOwnership::None)
        ->and($one->facts->editable)->toBeTrue()
        ->and($one->facts->missing)->toBe(['update'])
        ->and($one->facts->notNaming)->toEqual(['view' => finProtectorFactsShape($keys['view'], MethodShape::OneCheck, 'old.view')]);

    $second = $tree->policy('Policies\\Legacy\\MediaPolicy', finProtectorPolicyCode($tree->root.'Policies\\Legacy\\MediaPolicy', finProtectorFactsTaking($keys, $model), [User::class]));

    finProtectorNewProcess($tree);

    $two = finProtectorPlanFor($tree, $model);

    expect($two->facts?->movedFrom)->toBe([$second, $file])
        ->and($two->action)->toBe(PlanAction::Create)
        ->and($two->facts->editable)->toBeFalse()
        ->and($two->facts->missing)->toBe([]);
});

it('says of a moved model\'s old policy that still answers that a run may add to it, and names no file left behind', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view']));
    $class = $tree->root.'Policies\\PostPolicy';
    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($class, finProtectorMethods(['viewAny' => $keys['viewAny']]), [User::class]));

    $facts = finProtectorFactsFor($tree, $model);

    expect($facts->ownership)->toBe(PolicyOwnership::StillAnswering)
        ->and($facts->policy)->toBe($class)
        ->and($facts->policyFile)->toBe($file)
        ->and($facts->editable)->toBeTrue()
        ->and($facts->missing)->toBe(['view'])
        ->and($facts->movedFrom)->toBe([]);
});

it('says of a policy class that does not exist that it is gone, with Laravel\'s message', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $gone = $tree->root.'Policies\\LongGonePolicy';

    $tree->resource($model, only: ['viewAny'], add: ['before']);

    Gate::policy($model, $gone);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->facts?->gone)->toBeTrue()
        ->and($plan->facts->notMade)->toBe("Target class [{$gone}] does not exist.")
        ->and($plan->facts->ownership)->toBeNull()
        ->and($plan->facts->policy)->toBeNull()
        ->and($plan->facts->policyFile)->toBeNull()
        ->and($plan->facts->notRead)->toBeNull()
        // What the model declares is known all the same.
        ->and(array_keys($plan->facts->abilities))->toBe(['viewAny', 'before'])
        ->and($plan->facts->noMethod)->toBe(['before' => 'no-method-name'])
        ->and(PolicyPlanner::couldNotBeMade($plan))->toBeTrue();
});

it('says of a policy whose constructor throws that it could not be made, with the message alone on one line, and not that it is gone', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');

    $tree->resource($model);
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        "    public function __construct()\n    {\n        throw new \\RuntimeException(\"the ledger\\n   is closed\");\n    }\n",
    ));

    // Registered by hand, so the Gate's own map holds the class.
    Gate::policy($model, $tree->root.'Policies\\PostPolicy');

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->facts?->notMade)->toBe('the ledger is closed')
        ->and($plan->facts->gone)->toBeFalse()
        ->and($plan->facts->policy)->toBeNull()
        ->and($plan->refused)->toBe(["its policy could not be made: the ledger\n   is closed"])
        ->and(PolicyPlanner::couldNotBeMade($plan))->toBeTrue();
});

it('says of a registered policy whose file does not parse that it could not be made, and not that it is gone', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $class = $tree->root.'Policies\\PostPolicy';

    $tree->resource($model);
    $tree->policy('Policies\\PostPolicy', "<?php\n\nnamespace {$tree->root}Policies;\n\nclass PostPolicy\n{\n    public function viewAny(\n}\n");

    Gate::policy($model, $class);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->facts?->notMade)->toBeString()->not->toBe('')
        ->and($plan->refused)->toBe(["its policy could not be made: {$plan->facts->notMade}"])
        ->and($plan->facts->gone)->toBeFalse()
        ->and(PolicyPlanner::couldNotBeMade($plan))->toBeTrue();
});

it('carries the reason where a policy answers and could not be planned, and says that none answers where Laravel gave none', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post, only: ['viewAny'], add: ['before']);
    $tree->resource($order, only: ['viewAny']);

    // A Gate of the host's own that cannot list what is registered.
    Gate::swap(new class($post)
    {
        public function __construct(private readonly string $post) {}

        public function getPolicyFor(mixed $class): ?object
        {
            return $class === $this->post ? new stdClass : null;
        }
    });

    [$onPost, $onOrder] = finProtectorPlans($tree);

    expect($onPost->facts?->ownership)->toBeNull()
        ->and($onPost->facts->policy)->toBe(stdClass::class)
        ->and($onPost->facts->policyFile)->toBeNull()
        ->and($onPost->facts->notRead)->toStartWith('could not be planned: Call to undefined method ')
        ->and($onPost->facts->notRead)->toBe($onPost->refused[0])
        ->and($onPost->facts->noMethod)->toBe(['before' => 'no-method-name'])
        ->and($onPost->facts->notMade)->toBeNull()
        ->and(PolicyPlanner::couldNotBeMade($onPost))->toBeFalse()
        ->and($onOrder->facts?->ownership)->toBe(PolicyOwnership::None)
        ->and($onOrder->facts->policy)->toBeNull()
        ->and($onOrder->facts->notRead)->toBeNull()
        ->and($onOrder->refused[0])->toStartWith('could not be planned: Call to undefined method ');
});

it('carries the same where the plan of one model throws, and then nothing of its abilities', function (): void {
    $tree = HostTree::make();
    $flat = $tree->model('Models\\Post');
    $nested = $tree->model('Models\\Blog\\Post');
    $order = $tree->model('Models\\Blog\\Order');

    $tree->resource($nested, only: ['viewAny']);
    $tree->resource($order, only: ['viewAny']);

    $policy = $tree->root.'Policies\\PostPolicy';
    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($policy, '', [User::class]));

    // Left behind for the order, so its plan asks the Gate what is registered.
    $tree->policy('Policies\\Old\\OrderPolicy', finProtectorPolicyCode($tree->root.'Policies\\Old\\OrderPolicy', ''));

    app(PermissionRegistry::class)->entities();

    // It answers once, while the models are compared, and no more.
    Gate::swap(new class($nested, $policy)
    {
        private bool $asked = false;

        public function __construct(private readonly string $model, private readonly string $policy) {}

        public function getPolicyFor(mixed $class): ?object
        {
            return $class === $this->model ? new $this->policy : null;
        }

        /**
         * @return array<string, string>
         */
        public function policies(): array
        {
            if ($this->asked) {
                throw new RuntimeException('the list is closed');
            }

            $this->asked = true;

            return [];
        }
    });

    [$onPost, $onOrder] = finProtectorPlans($tree);

    expect($flat)->not->toBe($nested)
        ->and($onPost->refused)->toBe(['could not be planned: the list is closed'])
        ->and($onPost->facts)->toEqual(new PolicyFacts(policy: $policy, policyFile: $file, notRead: 'could not be planned: the list is closed'))
        ->and($onOrder->refused)->toBe(['could not be planned: the list is closed'])
        ->and($onOrder->facts)->toEqual(new PolicyFacts(ownership: PolicyOwnership::None));
});

it('carries the reason where the model\'s own policy is loaded and its file cannot be opened', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view', 'update']));
    $class = $tree->root.'Policies\\PostPolicy';

    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $class,
        finProtectorFactsMethod('viewAny', "return \$user->can('view_any_post');").finProtectorFactsMethod('view', 'return true;'),
        [User::class],
    ));

    expect(class_exists($class))->toBeTrue();

    unlink($file);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->facts?->notRead)->toBe("the file of {$class} cannot be read")
        ->and($plan->refused)->toBe([$plan->facts->notRead])
        ->and($plan->facts->ownership)->toBe(PolicyOwnership::Own)
        ->and($plan->facts->policy)->toBe($class)
        ->and($plan->facts->policyFile)->toBeNull()
        ->and($plan->facts->editable)->toBeFalse()
        ->and($plan->facts->missing)->toBe(['update'])
        ->and($plan->facts->notNaming)->toEqual([
            'viewAny' => finProtectorFactsShape($keys['viewAny'], MethodShape::Other),
            'view' => finProtectorFactsShape($keys['view'], MethodShape::Other),
        ]);
});

it('says of the role model under the shipped policy that it is the role model, and reads the host\'s own role policy for the facts alone', function (): void {
    $tree = HostTree::make();
    [$role, $keys] = finProtectorFactsRole($tree);

    $shipped = finProtectorPlanFor($tree, $role);

    expect($shipped->facts?->isRoleModel)->toBeTrue()
        ->and($shipped->facts->ownership)->toBeNull()
        ->and($shipped->facts->policy)->toBeNull()
        ->and($shipped->facts->abilities)->toBe(array_map(static fn (string $key): array => [$key], $keys))
        ->and($shipped->facts->missing)->toBe([])
        ->and($shipped->notes)->toBe(['the shipped role policy decides (registerRolePolicy)']);

    $class = $tree->root.'Policies\\RolePolicy';
    $file = $tree->policy('Policies\\RolePolicy', finProtectorPolicyCode(
        $class,
        finProtectorFactsMethod('before', 'return null;')
            .finProtectorFactsMethod('viewAny', "return \$user->can('{$keys['viewAny']}');")
            .finProtectorFactsMethod('view', "return \$user->can('{$keys['view']}');", 'private')
            .finProtectorFactsMethod('create', "return \$user->can('create_role');")
            .finProtectorFactsMethod('update', 'return true;')
            .finProtectorFactsMethod('delete', 'return $user->exists;'),
        [User::class],
    ));

    Gate::policy($role, $class);
    finProtectorNewProcess($tree);

    $lacks = array_values(array_diff(array_keys($keys), ['viewAny', 'view', 'create', 'update', 'delete']));
    $plan = finProtectorPlanFor($tree, $role);

    expect($lacks)->not->toBe([])
        ->and($plan->facts)->toEqual(new PolicyFacts(
            policy: $class,
            policyFile: $file,
            abilities: array_map(static fn (string $key): array => [$key], $keys),
            missing: $lacks,
            notPublic: ['view'],
            notNaming: [
                'create' => finProtectorFactsShape($keys['create'], MethodShape::OneCheck, 'create_role'),
                'update' => finProtectorFactsShape($keys['update'], MethodShape::Yes),
                'delete' => finProtectorFactsShape($keys['delete'], MethodShape::Other),
            ],
            hasBefore: true,
            isRoleModel: true,
        ))
        // What a run says and does is what it was.
        ->and($plan->action)->toBe(PlanAction::Skip)
        ->and($plan->notes)->toBe(["registerRolePolicy() is on, and {$class} is in force", 'it lacks '.implode(', ', $lacks)])
        ->and($plan->asides)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and($plan->file)->toBeNull();
});

it('reports nothing of the package\'s own role policy where a booted panel registered it', function (): void {
    $tree = HostTree::make();
    [$role] = finProtectorFactsRole($tree);

    Gate::policy($role, RolePolicy::class);
    finProtectorNewProcess($tree);

    $facts = finProtectorPlanFor($tree, $role)->facts;

    expect($facts?->isRoleModel)->toBeTrue()
        ->and($facts->policy)->toBe(RolePolicy::class)
        ->and($facts->policyFile)->toEndWith('RolePolicy.php')
        ->and($facts->notPublic)->toBe([])
        ->and($facts->notNaming)->toBe([])
        ->and($facts->hasBefore)->toBeFalse()
        ->and($facts->editable)->toBeFalse();
});

it('keeps the message of a host\'s role policy that could not be made beside the note a run prints today', function (string $case): void {
    $tree = HostTree::make();
    [$role] = finProtectorFactsRole($tree);
    $class = $tree->root.'Policies\\RolePolicy';

    if ($case === 'its constructor throws') {
        $tree->policy('Policies\\RolePolicy', finProtectorPolicyCode($class, "    public function __construct()\n    {\n        throw new \\RuntimeException('the ledger is closed');\n    }\n"));
    }

    Gate::policy($role, $class);
    finProtectorNewProcess($tree);

    $plan = finProtectorPlanFor($tree, $role);

    expect($plan->facts?->notMade)->toBe($case === 'its constructor throws' ? 'the ledger is closed' : "Target class [{$class}] does not exist.")
        ->and($plan->facts->gone)->toBe($case === 'its class is gone')
        ->and($plan->facts->isRoleModel)->toBeTrue()
        ->and($plan->facts->policy)->toBeNull()
        ->and($plan->action)->toBe(PlanAction::Skip)
        ->and($plan->notes)->toBe(['the shipped role policy decides (registerRolePolicy)'])
        ->and($plan->refused)->toBe([])
        // The run says of this model what it said before.
        ->and(PolicyPlanner::couldNotBeMade($plan))->toBeFalse();
})->with(['its class is gone', 'its constructor throws']);

it('knows nothing of a resource whose model class does not exist', function (): void {
    $tree = HostTree::make();
    $ghost = $tree->resource($tree->root.'Models\\Ghost');

    expect(finProtectorPlanFor($tree, $ghost)->facts)->toBeInstanceOf(PolicyFacts::class)->toEqual(new PolicyFacts);
});

it('keeps the facts of two models that would write one file, whose plans are both skipped', function (): void {
    $tree = HostTree::make();
    $one = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $other = $tree->packageModel('other/media', "Other{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($one, only: ['viewAny'], add: ['before']);
    $tree->resource($other, only: ['viewAny'], add: ['before']);

    foreach (finProtectorPlans($tree) as $plan) {
        expect($plan->action)->toBe(PlanAction::Skip)
            ->and($plan->facts?->ownership)->toBe(PolicyOwnership::None)
            ->and(array_keys($plan->facts->abilities))->toBe(['viewAny', 'before'])
            ->and($plan->facts->noMethod)->toBe(['before' => 'no-method-name']);
    }
});

it('carries the facts into a copy of a plan and into a run for named models, and has none on a plan made by hand', function (): void {
    [$tree, $model] = finProtectorFactsOfEveryKind();

    $tree->resource($tree->model('Models\\Order'));

    $plan = finProtectorPlanFor($tree, $model);
    $byHand = new PolicyPlan($model, PlanAction::Skip);

    expect($plan->facts)->toBeInstanceOf(PolicyFacts::class)
        ->and($plan->with(action: PlanAction::Skip)->facts)->toBe($plan->facts)
        ->and(finProtectorPlans($tree, [$model])[0]->facts)->toEqual($plan->facts)
        ->and($byHand->facts)->toBeNull()
        ->and(PolicyPlanner::couldNotBeMade($byHand))->toBeFalse()
        // The question is asked of the fact, not of the sentence.
        ->and(PolicyPlanner::couldNotBeMade($byHand->with(refused: ['its policy could not be made: a reason'])))->toBeFalse()
        ->and(PolicyPlanner::couldNotBeMade($byHand->with(facts: new PolicyFacts(notMade: 'a reason'))))->toBeTrue()
        ->and(PolicyPlanner::couldNotBeMade($byHand->with(facts: new PolicyFacts(notRead: 'a reason'))))->toBeFalse();
});

it('prints the same lines for a plan with its facts and without them', function (): void {
    [$tree, $model] = finProtectorFactsOfEveryKind();

    $lines = app(PlanLines::class);
    $ordinary = finProtectorPlanFor($tree, $model);
    $forced = app(PolicyPlanner::class)->plan(null, [$model])[0];

    foreach ([$ordinary, $forced] as $plan) {
        expect($plan->facts)->toBeInstanceOf(PolicyFacts::class);

        $without = $plan->with(facts: null);

        foreach ([PlanLines::RUN, PlanLines::DRY_RUN, PlanLines::PRODUCTION] as $mode) {
            foreach ([false, true] as $verbose) {
                expect($lines->line($without, $mode, $verbose))->toBe($lines->line($plan, $mode, $verbose));
            }

            expect($lines->count([$without], $mode))->toBe($lines->count([$plan], $mode));
        }
    }
});

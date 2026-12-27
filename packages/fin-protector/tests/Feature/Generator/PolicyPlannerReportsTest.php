<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Files\PhpFile;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Generator\UserType;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

/**
 * What a plan says: every note, every aside and every refusal, word for
 * word. The command prints these sentences as they stand here.
 *
 * A note reports and changes nothing. A refusal says what was due and is
 * not written. An aside is for a run that asks for more detail.
 */

/**
 * A resource of the app for the model, on the desk panel, whose attribute
 * takes every default ability away and adds none: it declares no ability.
 * $name is the class below Filament\Resources. Returns the class.
 */
function finProtectorReportsResourceWithNoAbility(HostTree $tree, string $model, string $name): string
{
    $class = $tree->root.'Filament\\Resources\\'.$name;
    $cut = (int) strrpos($class, '\\');

    $tree->policy($class, "<?php\n\nnamespace ".substr($class, 0, $cut).";\n\n"
        ."use Filament\\Resources\\Resource;\nuse FinityLabs\\FinProtector\\Attributes\\Permissions;\n\n"
        ."#[Permissions(except: ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])]\n"
        .'class '.substr($class, $cut + 1)." extends Resource\n{\n    protected static ?string \$model = \\{$model}::class;\n}\n");

    Filament::getPanel('desk')->resources([$class]);
    app(PermissionRegistry::class)->forget();

    return $class;
}

it('says which methods do not name their key: one written in the file, one the class inherits, and one for an ability with a dash', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view', 'update'], add: ['mark-paid', 'send-test']);
    $keys = finProtectorKeysOf($tree, $resource);

    // The base class: view and sendTest each ask for another key, markPaid asks for the key of mark-paid.
    $tree->policy('Policies\\BasePolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\BasePolicy',
        finProtectorMethods(['view' => 'post.read', 'markPaid' => $keys['mark-paid'], 'sendTest' => 'post.send']),
        [User::class],
    ));

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        finProtectorMethods(['viewAny' => $keys['viewAny'], 'update' => 'post.edit']),
        [User::class],
        'extends BasePolicy',
    ));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->add)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and($plan->notes)->toBe([
            "view does not name {$keys['view']}",
            "update does not name {$keys['update']}",
            "sendTest does not name {$keys['send-test']}",
        ]);
});

it('reports a method written to the package\'s own key for an ability no resource declares, also one whose ability had a dash, and no other undeclared method', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view']);
    $keys = finProtectorKeysOf($tree, $resource);

    $body = finProtectorMethods($keys)
        // Two methods the generator could have written, for abilities that are declared no longer.
        ."\n".finProtectorMethods(['archive' => 'post.archive', 'markPaid' => 'post.mark-paid'])
        // A one-liner written to another key pattern.
        ."\n".finProtectorMethods(['export' => 'Export:Post'])
        // A helper that names no key.
        ."\n    public function owns(User \$user): bool\n    {\n        return \$user->exists;\n    }\n"
        // A method nobody outside the class can call.
        ."\n".finProtectorMethods(['purge' => 'post.purge'], visibility: 'private')
        // Laravel's own hook, which is no ability.
        ."\n".finProtectorMethods(['before' => 'post.before']);

    $source = finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', $body, [User::class]);

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->result)->toBeNull()
        ->and($plan->source)->toBe($source)
        ->and($plan->refused)->toBe([])
        ->and($plan->notes)->toBe([
            'archive is for an ability no resource declares',
            'markPaid is for an ability no resource declares',
        ])
        ->and($plan->asides)->toBe(['it has a before() method, which may answer first']);
});

it('follows the configured key format in that rule', function (): void {
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal']);

    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view']);
    $keys = finProtectorKeysOf($tree, $resource);

    expect($keys)->toBe(['viewAny' => 'ViewAny:Post', 'view' => 'View:Post']);

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        finProtectorMethods([...$keys, 'archive' => 'Archive:Post', 'markPaid' => 'MarkPaid:Post', 'export' => 'post.export']),
        [User::class],
    ));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->notes)->toBe([
            'archive is for an ability no resource declares',
            'markPaid is for an ability no resource declares',
        ]);
});

it('asks the key builder the config names, as the registry does, and takes a builder that throws for no answer', function (): void {
    $tree = HostTree::make();

    $tree->policy('Support\\ShoutedKeys', "<?php\n\nnamespace {$tree->root}Support;\n\n"
        ."use FinityLabs\\FinProtector\\Contracts\\BuildsPermissionKeys;\nuse FinityLabs\\FinProtector\\Data\\Entity;\n\n"
        ."class ShoutedKeys implements BuildsPermissionKeys\n{\n"
        ."    public function key(Entity \$entity, string \$ability): string\n    {\n"
        ."        if (\$ability === 'explode') {\n            throw new \\RuntimeException('no key for this one');\n        }\n\n"
        ."        return strtoupper(class_basename((string) \$entity->model)).'/'.\$ability;\n    }\n}\n");

    config()->set('fin-protector.resolvers.keys', $tree->root.'Support\\ShoutedKeys');

    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view']);
    $keys = finProtectorKeysOf($tree, $resource);

    expect($keys)->toBe(['viewAny' => 'POST/viewAny', 'view' => 'POST/view']);

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        // archive is written to the host's own format, export to the package's, and the builder throws for explode.
        finProtectorMethods([...$keys, 'archive' => 'POST/archive', 'export' => 'post.export', 'explode' => 'POST/explode']),
        [User::class],
    ));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->refused)->toBe([])
        ->and($plan->notes)->toBe(['archive is for an ability no resource declares']);
});

it('says that a method which is not public cannot be called, and adds no second method of its name', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view', 'update']);
    $keys = finProtectorKeysOf($tree, $resource);

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        finProtectorMethods(['viewAny' => $keys['viewAny']])
            ."\n".finProtectorMethods(['view' => $keys['view']], visibility: 'private')
            ."\n".finProtectorMethods(['update' => 'post.edit'], visibility: 'protected'),
        [User::class],
    ));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->add)->toBe([])
        ->and($plan->result)->toBeNull()
        ->and($plan->refused)->toBe([])
        ->and($plan->notes)->toBe([
            'view is not public, so Laravel cannot call it',
            'update is not public, so Laravel cannot call it',
        ]);
});

it('writes no method for an ability that two resources of one model give two keys, and names both keys', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');

    $tree->resource($model, only: ['viewAny'], add: ['publish'], keys: ['publish' => 'desk.publish']);
    $tree->resource($model, only: ['viewAny'], add: ['publish'], panel: 'counter', as: 'Archive\\PostResource', keys: ['publish' => 'counter.publish']);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Create)
        ->and(array_keys($plan->add))->toBe(['viewAny'])
        ->and($plan->refused)->toBe(['publish has two keys (desk.publish, counter.publish): no method'])
        ->and($plan->notes)->toBe([])
        ->and($plan->result)->not->toContain('publish')
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');
});

it('says how many keys where an ability has more than two', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');

    $tree->resource($model, only: ['viewAny'], add: ['publish'], keys: ['publish' => 'desk.publish']);
    $tree->resource($model, only: ['viewAny'], add: ['publish'], panel: 'counter', as: 'Archive\\PostResource', keys: ['publish' => 'counter.publish']);
    $tree->resource($model, only: ['viewAny'], add: ['publish'], as: 'Old\\PostResource', keys: ['publish' => 'old.publish']);

    // The keys stand in the order of the model's entries, the first entry first.
    $inOrder = array_map(static fn ($entry): string => $entry->keys['publish'], app(PolicyPlanner::class)->models()[$model]);

    expect($inOrder)->toHaveCount(3)
        ->and($inOrder)->toEqualCanonicalizing(['desk.publish', 'counter.publish', 'old.publish']);

    $plan = finProtectorPlanFor($tree, $model);

    expect(array_keys($plan->add))->toBe(['viewAny'])
        ->and($plan->refused)->toBe(['publish has 3 keys ('.implode(', ', $inOrder).'): no method']);
});

it('plans no file for a model none of whose abilities can have a method', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');

    $tree->resource($model, only: ['viewAny'], keys: ['viewAny' => '123']);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Skip)
        ->and($plan->policy)->toBeNull()
        ->and($plan->file)->toBeNull()
        ->and($plan->result)->toBeNull()
        ->and($plan->add)->toBe([])
        ->and($plan->refused)->toBe(['viewAny has no key']);
});

it('writes no method for an ability with no key or with a name that cannot be a method, says which, and gives an ability with a dash its camel-case method', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny'], add: ['before', '__x', 'publish', 'Publish', 'audit', 'mark-paid'], keys: ['audit' => '123']);

    expect(array_keys(finProtectorEntry($resource, 'desk')->refused))->toBe(['audit']);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Create)
        ->and(array_keys($plan->add))->toBe(['viewAny', 'markPaid'])
        ->and($plan->add['markPaid'])->toBe("public function markPaid(AuthUser \$authUser, ?Post \$post = null): bool\n{\n    return \$authUser->can('post.mark-paid');\n}")
        ->and($plan->refused)->toBe([
            'before cannot be a method name',
            '__x cannot be a method name',
            'publish cannot be a method name',
            'Publish cannot be a method name',
            'audit has no key',
        ])
        ->and($plan->notes)->toBe([])
        ->and(substr_count((string) $plan->result, 'public function '))->toBe(2)
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');
});

it('says that an ability has no key where the key builder gave an empty one or threw', function (): void {
    $tree = HostTree::make();

    $tree->policy('Support\\PickyKeys', "<?php\n\nnamespace {$tree->root}Support;\n\n"
        ."use FinityLabs\\FinProtector\\Contracts\\BuildsPermissionKeys;\nuse FinityLabs\\FinProtector\\Data\\Entity;\n\n"
        ."class PickyKeys implements BuildsPermissionKeys\n{\n"
        ."    public function key(Entity \$entity, string \$ability): string\n    {\n"
        ."        if (\$ability === 'export') {\n            throw new \\RuntimeException('no key for this one');\n        }\n\n"
        ."        return \$ability === 'audit' ? '' : 'post.'.\$ability;\n    }\n}\n");

    config()->set('fin-protector.resolvers.keys', $tree->root.'Support\\PickyKeys');

    $model = $tree->model('Models\\Post');

    $tree->resource($model, only: ['viewAny'], add: ['audit', 'export']);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Create)
        ->and(array_keys($plan->add))->toBe(['viewAny'])
        ->and($plan->refused)->toBe(['audit has no key', 'export has no key']);
});

it('says an ability that can have no method in a note where the policy is one the run never edits', function (): void {
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $resource = $tree->resource($model, only: ['viewAny'], add: ['before']);
    $keys = finProtectorKeysOf($tree, $resource);

    $policy = "Acme{$tree->id}\\Media\\Policies\\MediaPolicy";

    $tree->file('vendor/acme/media/src/Policies/MediaPolicy.php', finProtectorPolicyCode($policy, finProtectorMethods(['viewAny' => $keys['viewAny']]), [User::class]));

    Gate::policy($model, $policy);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->file)->toBeNull()
        ->and($plan->refused)->toBe([])
        ->and($plan->notes)->toBe(['before cannot be a method name']);
});

it('keeps a complete policy of the app and still says which declared ability got no method', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny'], add: ['before']);
    $keys = finProtectorKeysOf($tree, $resource);

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => $keys['viewAny']]), [User::class]));

    $plan = finProtectorPlanFor($tree, $model);

    // The file is the run's to write, so what was due and is not written is a refusal here, and no note.
    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->result)->toBeNull()
        ->and($plan->notes)->toBe([])
        ->and($plan->refused)->toBe(['before cannot be a method name']);
});

it('skips a model whose policy in force cannot be read any more while a method is missing, with the reason', function (string $case): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);

    $class = $tree->root.'Policies\\PostPolicy';

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($class, finProtectorMethods(array_slice($keys, 0, 2, true)), [User::class]));

    // Laravel loads the policy as it stands. Then the file changes under the class.
    expect(class_exists($class))->toBeTrue();

    $now = match ($case) {
        'a file that does not parse' => "<?php\n\nnamespace {$tree->root}Policies;\n\nclass PostPolicy\n{\n    public function viewAny(\n}\n",
        'a file that holds another class' => finProtectorPolicyCode($tree->root.'Policies\\SomethingElse', finProtectorMethods(array_slice($keys, 0, 2, true)), [User::class]),
    };

    $tree->policy('Policies\\PostPolicy', $now);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Skip)
        ->and($plan->policy)->toBe($class)
        ->and($plan->file)->toBeNull()
        ->and($plan->result)->toBeNull()
        ->and($plan->add)->toBe([])
        ->and($plan->refused)->toBe([match ($case) {
            'a file that does not parse' => 'app/Policies/PostPolicy.php '.PhpFile::read($now),
            'a file that holds another class' => "app/Policies/PostPolicy.php: no class {$class} in the file",
        }])
        ->and($plan->refused[0])->not->toContain($tree->path());
})->with([
    'a file that does not parse',
    'a file that holds another class',
]);

it('skips a model whose target file is there and is no policy that can be added to, with the reason', function (string $case): void {
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($model);

    $class = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';

    $code = match ($case) {
        'a file that does not parse' => "<?php\n\nnamespace {$tree->root}Policies\\Vendor\\Media;\n\nclass MediaPolicy\n{\n    public function viewAny(\n}\n",
        'an interface' => "<?php\n\nnamespace {$tree->root}Policies\\Vendor\\Media;\n\ninterface MediaPolicy\n{\n}\n",
        'the class twice' => "<?php\n\nnamespace {$tree->root}Policies\\Vendor\\Media;\n\nclass MediaPolicy\n{\n}\n\nclass MediaPolicy\n{\n}\n",
    };

    $tree->policy('Policies\\Vendor\\Media\\MediaPolicy', $code);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Skip)
        ->and($plan->file)->toBeNull()
        ->and($plan->result)->toBeNull()
        ->and($plan->add)->toBe([])
        ->and($plan->refused)->toBe([match ($case) {
            'a file that does not parse' => 'app/Policies/Vendor/Media/MediaPolicy.php '.PhpFile::read($code),
            'an interface' => "app/Policies/Vendor/Media/MediaPolicy.php: {$class} is an interface, not a class",
            'the class twice' => "app/Policies/Vendor/Media/MediaPolicy.php: more than one {$class} in the file",
        }])
        ->and(class_exists($class, false))->toBeFalse()
        ->and(interface_exists($class, false))->toBeFalse();
})->with([
    'a file that does not parse',
    'an interface',
    'the class twice',
]);

it('keeps a policy that has no file to read where it lacks nothing, and skips it with the reason where a method is missing', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post, only: ['viewAny']);
    $tree->resource($order, only: ['viewAny', 'view']);

    // Two policies with no file of their own: PHP made each from a text.
    $onPost = 'FinProtectorPlannerPolicy'.ucfirst($tree->id).'A';
    $onOrder = 'FinProtectorPlannerPolicy'.ucfirst($tree->id).'B';

    eval("class {$onPost} { public function viewAny(\$user): bool { return \$user->can('post.viewAny'); } }");
    eval("class {$onOrder} { public function viewAny(\$user): bool { return \$user->can('order.viewAny'); } }");

    Gate::policy($post, $onPost);
    Gate::policy($order, $onOrder);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(2)
        ->and($plans[0]->action)->toBe(PlanAction::Keep)
        ->and($plans[0]->policy)->toBe($onPost)
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->refused)->toBe([])
        // What the method holds cannot be read either, and the registry says so for it.
        ->and($plans[0]->notes)->toBe(['viewAny does not name post.viewAny'])
        ->and($plans[1]->action)->toBe(PlanAction::Skip)
        ->and($plans[1]->policy)->toBe($onOrder)
        ->and($plans[1]->file)->toBeNull()
        ->and($plans[1]->add)->toBe([])
        ->and($plans[1]->refused)->toBe(["the file of {$onOrder} cannot be read"]);
});

it('notes a before() method and the reason the acting user is typed with the contract only for a run that asks for more detail', function (): void {
    $tree = HostTree::make();
    $clerk = $tree->userModel('Models\\Clerk', extendsBase: false);
    $agent = $tree->userModel('Models\\Agent');

    config()->set('auth.providers.users.model', $clerk);
    config()->set('auth.providers.counter-users.model', $agent);

    // Four models, each offered on both panels. The desk panel's user class does not extend the base user class.
    $models = [];
    $keys = [];

    foreach (['Guarded', 'Fresh', 'Narrow', 'Wide'] as $name) {
        $models[$name] = $tree->model('Models\\'.$name);
        $resource = $tree->resource($models[$name], only: ['viewAny', 'view']);

        $tree->resource($models[$name], panel: 'counter');

        $keys[$name] = finProtectorKeysOf($tree, $resource);
    }

    // A fifth, offered on the counter panel alone, whose user class extends the base class.
    $models['Plain'] = $tree->model('Models\\Plain');

    $tree->resource($models['Plain'], only: ['viewAny', 'view'], panel: 'counter');

    $why = app(UserType::class)->for(['desk', 'counter'])['note'];

    expect($why)->toBe('$authUser is typed with the contract '.Authorizable::class.": {$clerk} does not extend ".BaseUser::class)
        ->and(app(UserType::class)->for(['counter']))->toBe(['class' => BaseUser::class, 'note' => null]);

    // Guarded: complete, with a before() of its own.
    $tree->policy('Policies\\GuardedPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\GuardedPolicy',
        "    public function before(User \$user): ?bool\n    {\n        return null;\n    }\n\n".finProtectorMethods($keys['Guarded']),
        ['Illuminate\\Foundation\\Auth\\User'],
    ));

    // Fresh: no policy. Narrow: its method takes one panel's user class. Wide: its method takes the contract already, under an alias.
    $tree->policy('Policies\\NarrowPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\NarrowPolicy',
        finProtectorMethods(['viewAny' => $keys['Narrow']['viewAny']], 'Clerk $user'),
        [$clerk, $models['Narrow']],
    ));

    $tree->policy('Policies\\WidePolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\WidePolicy',
        finProtectorMethods(['viewAny' => $keys['Wide']['viewAny']], 'CanAsk $user'),
        [Authorizable::class.' as CanAsk', $models['Wide']],
    ));

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([
        $models['Guarded'] => PlanAction::Keep,
        $models['Fresh'] => PlanAction::Create,
        $models['Narrow'] => PlanAction::Add,
        $models['Wide'] => PlanAction::Add,
        $models['Plain'] => PlanAction::Create,
    ]);

    expect($plans[0]->asides)->toBe(['it has a before() method, which may answer first'])
        ->and($plans[0]->notes)->toBe([])
        // A new file is typed as the user type says, and the aside says why.
        ->and($plans[1]->add['view'])->toStartWith('public function view(Authorizable $authUser, Fresh $fresh): bool')
        ->and($plans[1]->result)->toContain("\nuse ".Authorizable::class.";\n")
        ->and($plans[1]->result)->not->toContain('AuthUser')
        ->and($plans[1]->asides)->toBe([$why])
        ->and($plans[1]->notes)->toBe([])
        // An added method is typed the same way, whatever the file's own methods take, with the same aside.
        ->and($plans[2]->add['view'])->toStartWith('public function view(Authorizable $authUser, Narrow $narrow): bool')
        ->and($plans[2]->result)->toContain("\nuse ".Authorizable::class.";\n")
        ->and($plans[2]->asides)->toBe([$why])
        ->and($plans[2]->notes)->toBe([])
        // Where the file has a name for the contract, that name is the type. The aside still says why it is the contract.
        ->and($plans[3]->add['view'])->toStartWith('public function view(CanAsk $authUser, Wide $wide): bool')
        ->and(substr_count((string) $plans[3]->result, "\nuse "))->toBe(2)
        ->and($plans[3]->asides)->toBe([$why])
        ->and($plans[3]->notes)->toBe([])
        // Where every user of the model's panels extends the base class, the type is the base class and there is nothing to explain.
        ->and($plans[4]->add['view'])->toStartWith('public function view(AuthUser $authUser, Plain $plain): bool')
        ->and($plans[4]->asides)->toBe([])
        ->and($plans[4]->notes)->toBe([]);
});

it('counts a method the class inherits as there, and does not add it again', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view', 'create']);
    $keys = finProtectorKeysOf($tree, $resource);

    $tree->policy('Policies\\BasePolicy', finProtectorPolicyCode($tree->root.'Policies\\BasePolicy', finProtectorMethods(['viewAny' => $keys['viewAny']]), [User::class]));
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['view' => $keys['view']]), [$model, User::class], 'extends BasePolicy'));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Add)
        ->and(array_keys($plan->add))->toBe(['create'])
        ->and($plan->notes)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and($plan->result)->not->toContain('function viewAny')
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');
});

it('counts a trait\'s method as there, and does not take it for one written in the file', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view', 'create', 'update']);
    $keys = finProtectorKeysOf($tree, $resource);

    // The trait: viewAny names its key, view names another, and archive is written to the key of an ability nobody declares.
    $tree->policy('Policies\\AnswersViews', str_replace('class AnswersViews', 'trait AnswersViews', finProtectorPolicyCode(
        $tree->root.'Policies\\AnswersViews',
        finProtectorMethods(['viewAny' => $keys['viewAny'], 'view' => 'post.read', 'archive' => 'post.archive']),
        [User::class],
    )));

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        "    use AnswersViews;\n\n".finProtectorMethods(['create' => $keys['create']]),
        [$model, User::class],
    ));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Add)
        ->and(array_keys($plan->add))->toBe(['update'])
        // The method that does not name its key is the trait's, and is still reported. The trait's archive is not this file's and gets no line.
        ->and($plan->notes)->toBe(["view does not name {$keys['view']}"])
        ->and($plan->refused)->toBe([])
        ->and($plan->result)->not->toContain('function viewAny')
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');
});

it('says that a written policy is not in force where Laravel gives none', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $onPost = $tree->resource($post, only: ['viewAny']);
    $onMedia = $tree->resource($media, only: ['viewAny']);

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $tree->policy('Policies\\PostPolicy', app(PolicyText::class)->newFile($tree->root.'Policies\\PostPolicy', $post, BaseUser::class, finProtectorKeysOf($tree, $onPost)));
    $tree->policy('Policies\\Vendor\\Media\\MediaPolicy', app(PolicyText::class)->newFile($tree->root.'Policies\\Vendor\\Media\\MediaPolicy', $media, BaseUser::class, finProtectorKeysOf($tree, $onMedia)));

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$post => PlanAction::Keep, $media => PlanAction::Keep])
        // The sentence is the plan's own, apart from its notes and with no hint: a line ends it by what the run registers.
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->notInForce)->toBe("not in force: Laravel gives no policy for {$post}")
        ->and($plans[1]->notes)->toBe([])
        ->and($plans[1]->notInForce)->toBe("not in force: Laravel gives no policy for {$media}");
});

it('says that a written policy is not in force where Laravel gives another model\'s', function (): void {
    $tree = HostTree::make();
    $flatPost = $tree->model('Models\\Post');
    $post = $tree->model('Models\\Blog\\Post');
    $flatMedia = $tree->model('Models\\Media');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $onPost = $tree->resource($post, only: ['viewAny']);
    $onMedia = $tree->resource($media, only: ['viewAny']);

    // A guess of the host's own that only knows flat policies: it gives each model the policy of its flat namesake.
    $root = $tree->root;

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $root.'Policies\\'.class_basename($class).'Policy');

    $postKeys = finProtectorKeysOf($tree, $onPost);
    $mediaKeys = finProtectorKeysOf($tree, $onMedia);

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class]));
    $tree->policy('Policies\\MediaPolicy', finProtectorPolicyCode($root.'Policies\\MediaPolicy', finProtectorMethods(['viewAny' => 'media.viewAny']), [User::class]));
    $tree->policy('Policies\\Blog\\PostPolicy', app(PolicyText::class)->newFile($root.'Policies\\Blog\\PostPolicy', $post, BaseUser::class, $postKeys));
    $tree->policy('Policies\\Vendor\\Media\\MediaPolicy', app(PolicyText::class)->newFile($root.'Policies\\Vendor\\Media\\MediaPolicy', $media, BaseUser::class, $mediaKeys));

    $plans = finProtectorPlans($tree);

    expect($flatPost)->not->toBe($post)
        ->and($flatMedia)->not->toBe($media)
        ->and(finProtectorActions($plans))->toBe([$post => PlanAction::Keep, $media => PlanAction::Keep])
        ->and($plans[0]->policy)->toBe($root.'Policies\\Blog\\PostPolicy')
        ->and($plans[0]->file)->toBe($tree->path('app/Policies/Blog/PostPolicy.php'))
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->notInForce)->toBe("not in force: Laravel gives {$root}Policies\\PostPolicy for {$post}")
        ->and($plans[1]->policy)->toBe($root.'Policies\\Vendor\\Media\\MediaPolicy')
        ->and($plans[1]->notes)->toBe([])
        ->and($plans[1]->notInForce)->toBe("not in force: Laravel gives {$root}Policies\\MediaPolicy for {$media}");
});

it('says of the role model that the shipped policy decides, or names the host\'s own policy and what it lacks, while the option is on', function (): void {
    $tree = HostTree::make();

    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy());
    app(PermissionRegistry::class)->forget();

    $role = app(PermissionRegistrar::class)->getRoleClass();

    expect(finProtectorPlanFor($tree, $role)->notes)->toBe(['the shipped role policy decides (registerRolePolicy)']);

    $keys = finProtectorKeysOf($tree, RoleResource::class);
    $class = $tree->root.'Policies\\RolePolicy';

    $tree->policy('Policies\\RolePolicy', app(PolicyText::class)->newFile($class, $role, BaseUser::class, array_slice($keys, 0, 1, true)));

    Gate::policy($role, $class);

    $plan = finProtectorPlanFor($tree, $role);

    expect($plan->action)->toBe(PlanAction::Skip)
        ->and($plan->notes)->toBe([
            "registerRolePolicy() is on, and {$class} is in force",
            'it lacks '.implode(', ', array_slice(array_keys($keys), 1)),
        ])
        ->and($plan->refused)->toBe([]);
});

it('says of a policy Laravel finds under a name of the host\'s own that it is in force under a name the run does not expect, and claims no second model', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $resource = $tree->resource($post, only: ['viewAny', 'view']);
    $keys = finProtectorKeysOf($tree, $resource);

    // The host's own naming rule: a model's policy is the class beside it whose name ends in Rules.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $rules = $tree->root.'Models\\PostRules';
    $source = finProtectorPolicyCode($rules, finProtectorMethods(['viewAny' => $keys['viewAny']]), [User::class]);
    $file = $tree->policy('Models\\PostRules', $source);

    $plan = finProtectorPlanFor($tree, $post);

    // Laravel gives the class for this model. It is registered for nothing, and the host has no second model.
    expect(Gate::getPolicyFor($post))->toBeInstanceOf($rules)
        ->and(in_array($rules, Gate::policies(), true))->toBeFalse()
        ->and(array_keys(app(PolicyPlanner::class)->models()))->toBe([$post])
        ->and($plan->action)->toBe(PlanAction::Skip)
        ->and($plan->policy)->toBe($rules)
        ->and($plan->file)->toBeNull()
        ->and($plan->notes)->toBe([
            "{$rules} is in force for this model under a name the run does not expect, and is not edited",
            'it lacks view',
        ])
        ->and(implode('; ', $plan->notes))->not->toContain('answers for more than this model')
        ->and($plan->refused)->toBe([])
        ->and($plan->writes())->toBeFalse()
        ->and(file_get_contents($file))->toBe($source);
});

it('keeps saying that a policy answers for more than this model where two models share it', function (): void {
    $tree = HostTree::make();
    $invoice = $tree->model('Models\\Invoice');
    $receipt = $tree->model('Models\\Receipt');

    $tree->resource($invoice, only: ['viewAny']);
    $tree->resource($receipt, only: ['viewAny']);

    $rules = $tree->root.'Access\\LedgerRules';

    $tree->policy('Access\\LedgerRules', finProtectorPolicyCode($rules, ''));

    Gate::policy($invoice, $rules);
    Gate::policy($receipt, $rules);

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$invoice => PlanAction::Skip, $receipt => PlanAction::Skip]);

    foreach ($plans as $plan) {
        expect($plan->notes)->toBe(["{$rules} answers for more than this model and is not edited", 'it lacks viewAny'])
            ->and(implode('; ', $plan->notes))->not->toContain('under a name the run does not expect')
            ->and($plan->refused)->toBe([])
            ->and($plan->writes())->toBeFalse();
    }
});

it('keeps saying that a policy answers for more than this model where a host\'s callback gives one class for two models', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $comment = $tree->model('Models\\Blog\\Comment');

    $tree->resource($post, only: ['viewAny']);
    $tree->resource($comment, only: ['viewAny']);

    // One class of the tree, named for neither model and registered for nothing: the host's rule gives it for every model.
    $everything = $tree->root.'Rules\\Everything';

    $tree->policy('Rules\\Everything', finProtectorPolicyCode($everything, ''));

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $everything);

    $plans = finProtectorPlans($tree);

    expect(Gate::getPolicyFor($post))->toBeInstanceOf($everything)
        ->and(Gate::getPolicyFor($comment))->toBeInstanceOf($everything)
        ->and(in_array($everything, Gate::policies(), true))->toBeFalse()
        ->and(finProtectorActions($plans))->toBe([$post => PlanAction::Skip, $comment => PlanAction::Skip]);

    // Of two models the sentence is true, so it stays.
    foreach ($plans as $plan) {
        expect($plan->notes)->toBe(["{$everything} answers for more than this model and is not edited", 'it lacks viewAny'])
            ->and(implode('; ', $plan->notes))->not->toContain('under a name the run does not expect')
            ->and($plan->refused)->toBe([])
            ->and($plan->writes())->toBeFalse();
    }
});

it('skips a resource that declares no ability and has no policy, with a note that the resource stays open', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $resource = finProtectorReportsResourceWithNoAbility($tree, $post, 'PostResource');

    $plan = finProtectorPlanFor($tree, $post);

    expect(finProtectorEntry($resource, 'desk')?->entity->abilities)->toBe([])
        ->and(Gate::getPolicyFor($post))->toBeNull()
        ->and($plan->action)->toBe(PlanAction::Skip)
        ->and($plan->notes)->toBe(['no ability is declared, so no policy is written and the resource stays open'])
        ->and($plan->refused)->toBe([])
        ->and($plan->policy)->toBeNull()
        ->and($plan->file)->toBeNull()
        ->and($plan->result)->toBeNull()
        ->and($plan->writes())->toBeFalse();
});

it('keeps a model that declares no ability where a policy is in force for it', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $resource = finProtectorReportsResourceWithNoAbility($tree, $post, 'PostResource');

    $policy = $tree->root.'Policies\\PostPolicy';
    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($policy, ''));

    $plan = finProtectorPlanFor($tree, $post);

    expect(finProtectorEntry($resource, 'desk')?->entity->abilities)->toBe([])
        ->and(Gate::getPolicyFor($post))->toBeInstanceOf($policy)
        ->and($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->policy)->toBe($policy)
        ->and($plan->file)->toBe($file)
        ->and($plan->notes)->toBe([])
        ->and($plan->refused)->toBe([]);
});

it('does not say the resource stays open where another model\'s policy answers for the model', function (): void {
    $tree = HostTree::make();
    $flat = $tree->model('Models\\Post');
    $nested = $tree->model('Models\\Blog\\Post');
    $resource = finProtectorReportsResourceWithNoAbility($tree, $nested, 'Blog\\PostResource');

    // The flat model's policy: Laravel's guess gives it for the model in the folder too.
    $policy = $tree->root.'Policies\\PostPolicy';

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($policy, finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class]));

    $plans = finProtectorPlans($tree);

    expect(finProtectorEntry($resource, 'desk')?->entity->abilities)->toBe([])
        ->and(class_exists($flat))->toBeTrue()
        ->and(Gate::getPolicyFor($nested))->toBeInstanceOf($policy)
        ->and($plans)->toHaveCount(1)
        ->and($plans[0]->model)->toBe($nested)
        // The resource is not open: the other model's policy decides. Nothing is due, and nothing is said.
        ->and($plans[0]->action)->toBe(PlanAction::Keep)
        ->and($plans[0]->notes)->toBe([])
        ->and(implode('; ', $plans[0]->notes))->not->toContain('the resource stays open')
        ->and($plans[0]->refused)->toBe([]);
});

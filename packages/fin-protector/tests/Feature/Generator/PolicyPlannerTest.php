<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

/**
 * One plan per model: what a run would do and why, with nothing written.
 *
 * Every test builds a host's project in a tree of its own, with its models,
 * its resources and, where the case needs one, a policy written by hand,
 * and asks the planner. finProtectorPlans() holds for every test that the
 * tree is the same before and after: the planner reads only.
 *
 * A test writes its files before the first question to the registry or the
 * planner, or asks for a resource's keys through finProtectorKeysOf(), which
 * renews the tree's loader: the loader remembers a class it did not find.
 */

/**
 * The role model, and the role screen put on the desk panel by the plugin,
 * with the option that registers the shipped role policy on or off.
 */
function finProtectorRoleOnDesk(bool $registersRolePolicy): string
{
    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy($registersRolePolicy));

    app(PermissionRegistry::class)->forget();

    return app(PermissionRegistrar::class)->getRoleClass();
}

/**
 * A host's own role policy, written into the tree and registered for the
 * role model. Returns [class, file].
 *
 * @param  array<string, string>  $keys  ability => key, one method each
 *
 * @return array{0: string, 1: string}
 */
function finProtectorHostRolePolicy(HostTree $tree, string $role, array $keys): array
{
    $class = $tree->root.'Policies\\RolePolicy';
    $file = $tree->policy('Policies\\RolePolicy', app(PolicyText::class)->newFile($class, $role, BaseUser::class, $keys));

    Gate::policy($role, $class);

    return [$class, $file];
}

it('plans a new policy at the target for a model that has none, with one method per declared ability', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');
    $resource = $tree->resource($model, add: ['publish']);
    $keys = finProtectorEntry($resource, 'desk')->keys;

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1);

    $plan = $plans[0];

    expect($plan)->toBeInstanceOf(PolicyPlan::class)
        ->and($plan->model)->toBe($model)
        ->and($plan->action)->toBe(PlanAction::Create)
        ->and($plan->policy)->toBe($tree->root.'Policies\\Blog\\PostPolicy')
        ->and($plan->file)->toBe($tree->path('app/Policies/Blog/PostPolicy.php'))
        ->and($plan->result)->toBe(app(PolicyText::class)->newFile($tree->root.'Policies\\Blog\\PostPolicy', $model, BaseUser::class, $keys))
        ->and(array_keys($plan->add))->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny', 'publish'])
        ->and($plan->add['update'])->toBe("public function update(AuthUser \$authUser, Post \$post): bool\n{\n    return \$authUser->can('blog.post.update');\n}")
        ->and($plan->add['viewAny'])->toBe("public function viewAny(AuthUser \$authUser): bool\n{\n    return \$authUser->can('blog.post.viewAny');\n}")
        ->and($plan->add['publish'])->toBe("public function publish(AuthUser \$authUser, ?Post \$post = null): bool\n{\n    return \$authUser->can('blog.post.publish');\n}")
        ->and($plan->result)->toContain("\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n")
        ->and($plan->replace)->toBe([])
        ->and($plan->old)->toBe([])
        ->and($plan->source)->toBeNull()
        ->and($plan->warnings)->toBe([])
        ->and($plan->notes)->toBe([])
        ->and($plan->asides)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and($plan->package)->toBeNull()
        ->and($plan->writes())->toBeTrue()
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');

    // Each method the plan lists is in the file it would write, as the file holds it.
    foreach ($plan->add as $method) {
        expect($plan->result)->toContain(finProtectorIndented($method));
    }
});

it('makes one plan for a model that two resources on two panels offer, with the abilities of both, the first resource first', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $first = $tree->resource($model, only: ['viewAny', 'view'], add: ['publish']);
    $second = $tree->resource($model, only: ['view', 'delete'], add: ['archive'], panel: 'counter', as: 'Archive\\PostResource');

    $onDesk = finProtectorEntry($first, 'desk')->keys;
    $onCounter = finProtectorEntry($second, 'counter')->keys;

    expect(array_keys($onDesk))->toBe(['viewAny', 'view', 'publish'])
        ->and(array_keys($onCounter))->toBe(['view', 'delete', 'archive']);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->model)->toBe($model)
        ->and($plans[0]->action)->toBe(PlanAction::Create)
        ->and(array_keys($plans[0]->add))->toBe(['viewAny', 'view', 'publish', 'delete', 'archive'])
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->result)->toBe(app(PolicyText::class)->newFile($tree->root.'Policies\\PostPolicy', $model, BaseUser::class, $onDesk + $onCounter));
});

it('makes one plan per model in the registry\'s order, and one plan where the run is narrowed to one model', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Shop\\Order');

    $tree->resource($post);
    $tree->resource($order);

    $plans = finProtectorPlans($tree);

    expect(array_map(static fn (PolicyPlan $plan): string => $plan->model, $plans))->toBe([$post, $order]);

    $narrowed = finProtectorPlans($tree, [$order]);

    expect($narrowed)->toHaveCount(1)
        ->and($narrowed[0])->toEqual($plans[1])
        ->and(finProtectorPlans($tree, ['\\'.strtolower($post)]))->toEqual([$plans[0]])
        ->and(finProtectorPlans($tree, []))->toBe([])
        ->and(finProtectorPlans($tree, [$tree->root.'Models\\Nothing']))->toBe([]);
});

it('lists each resource model once, with its entries on every panel', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Shop\\Order');

    $tree->resource($post);
    $tree->resource($order);
    $tree->resource($tree->root.'Models\\Ghost');
    $tree->resource($post, panel: 'counter');

    $models = app(PolicyPlanner::class)->models();

    expect(array_keys($models))->toBe([$post, $order])
        ->and(array_map(static fn ($entry): string => $entry->entity->panel, $models[$post]))->toBe(['desk', 'counter'])
        ->and(array_map(static fn ($entry): string => $entry->entity->panel, $models[$order]))->toBe(['desk'])
        ->and($models[$post][0])->toBe(finProtectorEntry($tree->root.'Filament\\Resources\\PostResource', 'desk'));
});

it('adds the methods an existing policy lacks as AuthUser $authUser, in the order they are declared, with the one import they need, and changes nothing else of a file whose own methods say User $user', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view', 'create', 'update', 'delete']);
    $keys = finProtectorKeysOf($tree, $resource);

    $class = $tree->root.'Policies\\PostPolicy';
    $source = finProtectorPolicyCode($class, finProtectorMethods(['view' => $keys['view'], 'viewAny' => $keys['viewAny']]), [$model, User::class]);
    $file = $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorPlanFor($tree, $model);

    $added = [
        'create' => "public function create(AuthUser \$authUser): bool\n{\n    return \$authUser->can('post.create');\n}",
        'update' => "public function update(AuthUser \$authUser, Post \$post): bool\n{\n    return \$authUser->can('post.update');\n}",
        'delete' => "public function delete(AuthUser \$authUser, Post \$post): bool\n{\n    return \$authUser->can('post.delete');\n}",
    ];

    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->policy)->toBe($class)
        ->and($plan->file)->toBe($file)
        ->and($plan->add)->toBe($added)
        ->and($plan->source)->toBe($source)
        ->and($plan->notes)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and($plan->warnings)->toBe([])
        ->and($plan->writes())->toBeTrue();

    // The result is the source with one import after its last one and the three methods before the closing brace. Every other byte is the source's own: its two methods still say User $user.
    $body = implode("\n\n", array_map(finProtectorIndented(...), $added));
    $import = "use Illuminate\\Foundation\\Auth\\User as AuthUser;\n";
    $imported = str_replace('use '.User::class.";\n", 'use '.User::class.";\n".$import, $source);

    expect(substr_count($source, 'use '.User::class.";\n"))->toBe(1)
        ->and($plan->result)->toBe(substr($imported, 0, -3)."\n\n".$body."\n}\n")
        ->and(str_replace([$import, "\n\n".$body], '', (string) $plan->result))->toBe($source)
        ->and(substr_count((string) $plan->result, 'User $user'))->toBe(2)
        ->and(substr_count((string) $plan->result, "\nuse "))->toBe(substr_count($source, "\nuse ") + 1)
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');
});

it('keeps a policy that has every method, each naming its key, and says nothing about it', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, add: ['mark-paid']);
    $keys = finProtectorKeysOf($tree, $resource);

    $class = $tree->root.'Policies\\PostPolicy';
    $source = app(PolicyText::class)->newFile($class, $model, BaseUser::class, $keys);
    $file = $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->policy)->toBe($class)
        ->and($plan->file)->toBe($file)
        ->and($plan->source)->toBe($source)
        ->and($plan->result)->toBeNull()
        ->and($plan->add)->toBe([])
        ->and($plan->notes)->toBe([])
        ->and($plan->asides)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and($plan->writes())->toBeFalse();
});

it('writes an added method as AuthUser $authUser in a policy a host keeps by hand that way, under the name the file has for the base user class and with no import', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Mail\\SentEmail');
    $resource = $tree->resource($model, only: ['viewAny', 'view'], add: ['resend']);
    $keys = finProtectorKeysOf($tree, $resource);

    // The shape of a policy a host keeps by hand: strict types, a trait, the base user class under an alias, and a variable of its own.
    $class = $tree->root.'Policies\\Mail\\SentEmailPolicy';
    $source = "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$tree->root}Policies\\Mail;\n\n"
        ."use {$model};\nuse Illuminate\\Auth\\Access\\HandlesAuthorization;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\n"
        ."class SentEmailPolicy\n{\n    use HandlesAuthorization;\n\n"
        ."    public function viewAny(AuthUser \$authUser): bool\n    {\n        return \$authUser->can('{$keys['viewAny']}');\n    }\n\n"
        ."    public function view(AuthUser \$authUser, SentEmail \$sentEmail): bool\n    {\n        return \$authUser->can('{$keys['view']}');\n    }\n\n"
        ."    public function owns(SentEmail \$record): bool\n    {\n        return true;\n    }\n\n"
        ."}\n";

    $file = $tree->policy('Policies\\Mail\\SentEmailPolicy', $source);

    $plan = finProtectorPlanFor($tree, $model);

    $resend = "public function resend(AuthUser \$authUser, ?SentEmail \$sentEmail = null): bool\n{\n    return \$authUser->can('{$keys['resend']}');\n}";

    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->file)->toBe($file)
        ->and($plan->add)->toBe(['resend' => $resend])
        ->and($plan->notes)->toBe([])
        ->and($plan->asides)->toBe([])
        ->and($plan->result)->toBe(substr($source, 0, -3)."\n".finProtectorIndented($resend)."\n}\n")
        ->and(substr_count((string) $plan->result, "\nuse "))->toBe(substr_count($source, "\nuse "))
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');
});

it('writes an added method as AuthUser $authUser whatever the file\'s own methods say, and names the base user class as the file does, else under the alias, else in full', function (string $case): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $clerk = $tree->userModel('Models\\Clerk');
    $agent = $tree->userModel('Models\\Agent');
    $resource = $tree->resource($model, add: ['publish']);

    if ($case === 'another user class on a second panel') {
        config()->set('auth.providers.users.model', $clerk);
        config()->set('auth.providers.counter-users.model', $agent);

        $tree->resource($model, panel: 'counter');
    }

    $keys = finProtectorKeysOf($tree, $resource);
    $declared = array_diff_key($keys, ['publish' => true]);
    $base = BaseUser::class;
    $alias = $base.' as AuthUser';

    // What the file's methods for declared abilities write, what the file imports, what the added method is typed with, and the import it brings.
    [$body, $imports, $type, $import] = match ($case) {
        'the panel\'s own user class' => [finProtectorMethods($declared), [$model, User::class], 'AuthUser', $alias],
        'two types' => [
            finProtectorMethods(array_slice($declared, 0, 3, true), 'Clerk $user').finProtectorMethods(array_slice($declared, 3, null, true), 'Agent $user'),
            [$clerk, $agent, $model],
            'AuthUser',
            $alias,
        ],
        'no type' => [finProtectorMethods($declared, '$user'), [$model], 'AuthUser', $alias],
        'a nullable type' => [finProtectorMethods($declared, '?User $user'), [$tree->root.'Models\\User', $model], 'AuthUser', $alias],
        'a class that does not exist' => [finProtectorMethods($declared, 'Ghost $user'), [$model], 'AuthUser', $alias],
        'another user class on a second panel' => [finProtectorMethods($declared, 'Clerk $user'), [$clerk, $model], 'AuthUser', $alias],
        // The file has a name for the base user class already: that name is the type, whatever it is.
        'the base user class under its own short name' => [finProtectorMethods($declared), [$model, $base], 'User', null],
        'the base user class under another alias' => [finProtectorMethods($declared, 'Authenticatable $user'), [$model, $base.' as Authenticatable'], 'Authenticatable', null],
        'the base user class under the alias, and the methods written by hand as a run writes them' => [
            str_replace('$user->can(', '$authUser->can(', finProtectorMethods($declared, 'AuthUser $authUser')),
            [$model, $alias],
            'AuthUser',
            null,
        ],
        // The name AuthUser means another class in this file: the base user class is written in full, and nothing is imported.
        'the name AuthUser imported for another class' => [finProtectorMethods($declared, 'AuthUser $user'), [$clerk.' as AuthUser', $model], '\\'.$base, null],
        'the name AuthUser written bare for a class of the file\'s own namespace' => [finProtectorMethods($declared, 'AuthUser $user'), [$model], '\\'.$base, null],
    };

    $source = finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', $body, $imports);

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorPlanFor($tree, $model);
    $publish = "public function publish({$type} \$authUser, ?Post \$post = null): bool\n{\n    return \$authUser->can('post.publish');\n}";

    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->add)->toBe(['publish' => $publish])
        ->and($plan->asides)->toBe([])
        ->and($plan->result)->toEndWith("\n\n".finProtectorIndented($publish)."\n}\n")
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');

    if ($import === null) {
        expect(substr_count((string) $plan->result, "\nuse "))->toBe(substr_count($source, "\nuse "))
            ->and($plan->result)->toBe(substr($source, 0, -3)."\n\n".finProtectorIndented($publish)."\n}\n");
    } else {
        expect($plan->result)->toContain("\nuse {$import};\n")
            ->and(substr_count((string) $plan->result, "\nuse "))->toBe(substr_count($source, "\nuse ") + 1)
            // With the import and the method taken out again, the file is the developer's own, byte for byte.
            ->and(str_replace(["use {$import};\n", "\n\n".finProtectorIndented($publish)], '', (string) $plan->result))->toBe($source);
    }
})->with([
    'the panel\'s own user class',
    'two types',
    'no type',
    'a nullable type',
    'a class that does not exist',
    'another user class on a second panel',
    'the base user class under its own short name',
    'the base user class under another alias',
    'the base user class under the alias, and the methods written by hand as a run writes them',
    'the name AuthUser imported for another class',
    'the name AuthUser written bare for a class of the file\'s own namespace',
]);

it('types an added method with the contract where a panel\'s user class does not extend the base user class, under the contract\'s own short name, else in full', function (string $case): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $clerk = $tree->userModel('Models\\Clerk', extendsBase: false);

    config()->set('auth.providers.counter-users.model', $clerk);

    $resource = $tree->resource($model, add: ['publish']);
    $tree->resource($model, panel: 'counter');

    $keys = finProtectorKeysOf($tree, $resource);
    $declared = array_diff_key($keys, ['publish' => true]);
    $contract = 'Illuminate\\Contracts\\Auth\\Access\\Authorizable';

    [$body, $imports, $type, $import] = match ($case) {
        'a file that does not name the contract' => [finProtectorMethods($declared), [$model, User::class], 'Authorizable', $contract],
        'a file that imports the contract' => [finProtectorMethods($declared, 'Authorizable $user'), [$contract, $model], 'Authorizable', null],
        'a file that imports the contract under an alias' => [finProtectorMethods($declared, 'CanAsk $user'), [$contract.' as CanAsk', $model], 'CanAsk', null],
        'a file in which Authorizable is another class' => [finProtectorMethods($declared), ['Illuminate\\Foundation\\Auth\\Access\\Authorizable', $model, User::class], '\\'.$contract, null],
    };

    $source = finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', $body, $imports);

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorPlanFor($tree, $model);
    $publish = "public function publish({$type} \$authUser, ?Post \$post = null): bool\n{\n    return \$authUser->can('post.publish');\n}";

    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->add)->toBe(['publish' => $publish])
        // Why the type is the contract is said to a run that asks for more.
        ->and($plan->asides)->toBe(['$authUser is typed with the contract '.$contract.': '.$clerk.' does not extend '.BaseUser::class])
        ->and(substr_count((string) $plan->result, "\nuse "))->toBe(substr_count($source, "\nuse ") + ($import === null ? 0 : 1))
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');

    if ($import !== null) {
        expect($plan->result)->toContain("\nuse {$import};\n");
    }
})->with([
    'a file that does not name the contract',
    'a file that imports the contract',
    'a file that imports the contract under an alias',
    'a file in which Authorizable is another class',
]);

it('writes an added method that answers a user of each of two user classes with a boolean, where the type of the file\'s own methods would be a TypeError for one of them', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $clerk = $tree->userModel('Models\\Clerk');
    $agent = $tree->userModel('Models\\Agent');

    config()->set('auth.providers.users.model', $clerk);
    config()->set('auth.providers.counter-users.model', $agent);

    $resource = $tree->resource($model, add: ['publish']);
    $tree->resource($model, panel: 'counter');

    $keys = finProtectorKeysOf($tree, $resource);

    // The file's own methods take the desk panel's user class. The counter panel's users are of another.
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        finProtectorMethods(array_diff_key($keys, ['publish' => true]), 'Clerk $user'),
        [$clerk, $model],
    ));

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Add)
        ->and(array_keys($plan->add))->toBe(['publish'])
        ->and($plan->result)->toContain('public function publish(AuthUser $authUser, ?Post $post = null): bool')
        ->and($plan->result)->toContain("\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n");

    // The policy's own class is loaded already, so the result is loaded under a name used once.
    $load = function (string $text, string $suffix) use ($tree): object {
        $name = 'PostPolicy'.ucfirst($tree->id).$suffix;

        $tree->policy('Policies\\'.$name, str_replace('class PostPolicy', 'class '.$name, $text));

        $class = $tree->root.'Policies\\'.$name;

        return new $class;
    };

    $written = $load((string) $plan->result, 'Written');

    expect($written->publish(new $clerk(['id' => 1])))->toBeFalse()
        ->and($written->publish(new $agent(['id' => 2])))->toBeFalse()
        ->and($written->publish(new $agent(['id' => 2]), new $model))->toBeFalse();

    // The counter-proof: the same text with the added method typed as the file's other methods are.
    $narrow = str_replace('public function publish(AuthUser $authUser', 'public function publish(Clerk $authUser', (string) $plan->result);

    expect($narrow)->not->toBe($plan->result)
        ->and(finProtectorLint($narrow))->toBe('ok');

    $typed = $load($narrow, 'Typed');

    expect($typed->publish(new $clerk(['id' => 1])))->toBeFalse()
        ->and(fn () => $typed->publish(new $agent(['id' => 2])))->toThrow(TypeError::class);
});

it('adds to a policy registered by hand at a place no guess reaches, and plans no file at the target', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);

    $class = $tree->root.'Access\\PostRules';
    $file = $tree->policy('Access\\PostRules', finProtectorPolicyCode($class, finProtectorMethods(array_slice($keys, 0, 4, true)), [User::class]));

    Gate::policy($model, $class);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Add)
        ->and($plans[0]->policy)->toBe($class)
        ->and($plans[0]->file)->toBe($file)
        ->and(array_keys($plans[0]->add))->toBe(['delete', 'deleteAny'])
        ->and($plans[0]->add['delete'])->toBe("public function delete(AuthUser \$authUser, Post \$post): bool\n{\n    return \$authUser->can('post.delete');\n}")
        ->and($plans[0]->notes)->toBe([])
        // The file named neither the base user class nor the model: the two imports the new methods need come with them.
        ->and($plans[0]->result)->toContain("\nuse ".User::class.";\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\nuse {$model};\n")
        ->and(finProtectorLint((string) $plans[0]->result))->toBe('ok')
        ->and($plans[0]->file)->not->toBe($tree->path('app/Policies/PostPolicy.php'));
});

it('imports the model only where an added method takes a record', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'create']);
    $keys = finProtectorKeysOf($tree, $resource);

    $source = finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => $keys['viewAny']]), [User::class]);

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorPlanFor($tree, $model);

    $create = "public function create(AuthUser \$authUser): bool\n{\n    return \$authUser->can('post.create');\n}";
    $imported = str_replace('use '.User::class.";\n", 'use '.User::class.";\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n", $source);

    // create is asked with the model's class alone: the method names no record, so the file needs no import for the model.
    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->add)->toBe(['create' => $create])
        ->and($plan->result)->toBe(substr($imported, 0, -3)."\n\n".finProtectorIndented($create)."\n}\n")
        ->and($plan->result)->not->toContain("use {$model};");
});

it('gives a model that a namesake\'s policy answers a policy of its own, says whose policy answered, and leaves that file out', function (): void {
    $tree = HostTree::make();
    $flat = $tree->model('Models\\Post');
    $nested = $tree->model('Models\\Blog\\Post');

    $tree->resource($nested);

    $policy = $tree->root.'Policies\\PostPolicy';
    $namesake = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($policy, finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class]));

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->model)->toBe($nested)
        ->and($plans[0]->action)->toBe(PlanAction::Create)
        ->and($plans[0]->policy)->toBe($tree->root.'Policies\\Blog\\PostPolicy')
        ->and($plans[0]->file)->toBe($tree->path('app/Policies/Blog/PostPolicy.php'))
        ->and($plans[0]->notes)->toBe(["until now {$policy}, the policy of {$flat}, answered"])
        ->and($plans[0]->warnings)->toBe([])
        ->and($plans[0]->refused)->toBe([])
        ->and(count($plans[0]->add))->toBe(6)
        ->and($plans[0]->file)->not->toBe($namesake);
});

it('names the model a namesake\'s policy is registered for, where the policy is named after no model', function (): void {
    $tree = HostTree::make();
    $invoice = $tree->model('Models\\Invoice');
    $receipt = $tree->model('Models\\Receipt');
    $rules = $tree->root.'Access\\LedgerRules';

    $tree->resource($receipt, only: ['viewAny']);
    $tree->policy('Access\\LedgerRules', finProtectorPolicyCode($rules, finProtectorMethods(['viewAny' => 'invoice.viewAny']), [User::class]));

    // The policy is registered for the invoice alone. A guess of the host's own gives it for the receipt too.
    Gate::policy($invoice, $rules);
    Gate::guessPolicyNamesUsing(static fn (): string => $rules);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->model)->toBe($receipt)
        ->and($plans[0]->action)->toBe(PlanAction::Create)
        ->and($plans[0]->file)->toBe($tree->path('app/Policies/ReceiptPolicy.php'))
        ->and($plans[0]->notes)->toBe(["until now {$rules}, the policy of {$invoice}, answered"])
        ->and($plans[0]->refused)->toBe([]);
});

it('adds to the old policy of a moved model where it still answers, says where the policy would sit, and creates no second file', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);

    $policy = $tree->root.'Policies\\PostPolicy';
    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($policy, finProtectorMethods(array_slice($keys, 0, 2, true)), [$model, User::class]));

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Add)
        ->and($plans[0]->policy)->toBe($policy)
        ->and($plans[0]->file)->toBe($file)
        ->and(array_keys($plans[0]->add))->toBe(['create', 'update', 'delete', 'deleteAny'])
        ->and($plans[0]->notes)->toBe(['its policy would normally sit at app/Policies/Blog/PostPolicy.php'])
        ->and($plans[0]->warnings)->toBe([])
        ->and($plans[0]->refused)->toBe([]);
});

it('reports a subclass that its parent\'s policy answers, with what that policy lacks for it, and writes nothing', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $draft = $tree->model('Models\\Special\\Draft', extends: $post);
    $resource = $tree->resource($draft, only: ['viewAny', 'view'], add: ['publish']);
    $keys = finProtectorKeysOf($tree, $resource);

    $rules = $tree->root.'Access\\PostRules';

    $tree->policy('Access\\PostRules', finProtectorPolicyCode($rules, finProtectorMethods(['viewAny' => 'post.viewAny', 'view' => $keys['view']]), [User::class]));

    Gate::policy($post, $rules);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->model)->toBe($draft)
        ->and($plans[0]->action)->toBe(PlanAction::Skip)
        ->and($plans[0]->policy)->toBe($rules)
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->add)->toBe([])
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->notes)->toBe([
            "answered by {$rules}, the policy of {$post}",
            'it lacks publish',
            "viewAny does not name {$keys['viewAny']}",
        ])
        ->and($plans[0]->writes())->toBeFalse();
});

it('names the parent class whose policy answers, also where it is not the class the model extends', function (string $case): void {
    $tree = HostTree::make();
    $rules = $tree->root.'Access\\PostRules';
    $post = $tree->model('Models\\Post', usePolicy: $case === 'named by its attribute' ? $rules : null);
    $piece = $tree->model('Models\\Special\\Piece', extends: $post);
    $draft = $tree->model('Models\\Special\\Draft', extends: $piece);

    $tree->resource($draft, only: ['viewAny']);
    $tree->policy('Access\\PostRules', finProtectorPolicyCode($rules, finProtectorMethods(['viewAny' => 'special.draft.viewAny']), [User::class]));

    if ($case === 'registered for it') {
        Gate::policy($post, $rules);
    } else {
        // The attribute stands two classes up. Laravel gives the policy for the subclass by a guess of the host's own.
        Gate::guessPolicyNamesUsing(static fn (): string => $rules);
    }

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->model)->toBe($draft)
        ->and($plans[0]->action)->toBe(PlanAction::Skip)
        ->and($plans[0]->policy)->toBe($rules)
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->notes)->toBe(["answered by {$rules}, the policy of {$post}"]);
})->with([
    'registered for it',
    'named by its attribute',
]);

it('reports a policy that is registered for two models and edits it for neither', function (): void {
    $tree = HostTree::make();
    $invoice = $tree->model('Models\\Invoice');
    $receipt = $tree->model('Models\\Receipt');

    $tree->resource($invoice, only: ['viewAny', 'view']);
    $tree->resource($receipt, only: ['viewAny', 'view']);

    $rules = $tree->root.'Access\\LedgerRules';
    $file = $tree->policy('Access\\LedgerRules', finProtectorPolicyCode($rules, finProtectorMethods(['viewAny' => 'invoice.viewAny']), [User::class]));

    Gate::policy($invoice, $rules);
    Gate::policy($receipt, $rules);

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$invoice => PlanAction::Skip, $receipt => PlanAction::Skip])
        ->and($plans[0]->policy)->toBe($rules)
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->notes)->toBe(["{$rules} answers for more than this model and is not edited", 'it lacks view'])
        ->and($plans[1]->file)->toBeNull()
        ->and($plans[1]->refused)->toBe([])
        ->and($plans[1]->notes)->toBe(["{$rules} answers for more than this model and is not edited", 'it lacks view', 'viewAny does not name receipt.viewAny'])
        ->and(file_exists($file))->toBeTrue();
});

it('edits one flat policy for neither of two resource models it answers, also where the run is narrowed to one of them', function (): void {
    $tree = HostTree::make();
    $blog = $tree->model('Models\\Blog\\Post');
    $news = $tree->model('Models\\News\\Post');

    $tree->resource($blog, only: ['viewAny', 'view']);
    $tree->resource($news, only: ['viewAny', 'view']);

    $flat = $tree->root.'Policies\\PostPolicy';

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($flat, finProtectorMethods(['viewAny' => 'blog.post.viewAny']), [User::class]));

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$blog => PlanAction::Skip, $news => PlanAction::Skip]);

    foreach ($plans as $plan) {
        expect($plan->policy)->toBe($flat)
            ->and($plan->file)->toBeNull()
            ->and($plan->result)->toBeNull()
            ->and($plan->add)->toBe([])
            ->and($plan->refused)->toBe([]);
    }

    expect($plans[0]->notes)->toBe(["{$flat} answers for more than this model and is not edited", 'it lacks view'])
        ->and($plans[1]->notes)->toBe(["{$flat} answers for more than this model and is not edited", 'it lacks view', 'viewAny does not name news.post.viewAny']);

    // One model alone cannot show that the policy also answers the other: the other is counted, though it is not asked for.
    expect(finProtectorPlans($tree, [$blog]))->toEqual([$plans[0]])
        ->and(finProtectorPlans($tree, [$news]))->toEqual([$plans[1]]);
});

it('names an old policy file that looks like the model\'s from before a move in a warning of its own, and still plans the new policy', function (string $name, string $old, string $oldFile, string $targetFile): void {
    $tree = HostTree::make();
    $model = $tree->model($name);

    $tree->resource($model);
    $tree->policy($old, finProtectorPolicyCode($tree->root.$old, finProtectorMethods(['viewAny' => 'old.viewAny']), [User::class]));

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Create)
        ->and($plans[0]->file)->toBe($tree->path($targetFile))
        ->and($plans[0]->warnings)->toBe(["{$oldFile} looks like this model's policy from before a move"])
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->refused)->toBe([])
        ->and(count($plans[0]->add))->toBe(6);
})->with([
    'a model under Models' => ['Models\\Blog\\Post', 'Policies\\News\\PostPolicy', 'app/Policies/News/PostPolicy.php', 'app/Policies/Blog/PostPolicy.php'],
    'a model outside Models' => ['Domain\\Sales\\Invoice', 'Domain\\Shop\\Policies\\InvoicePolicy', 'app/Domain/Shop/Policies/InvoicePolicy.php', 'app/Domain/Sales/Policies/InvoicePolicy.php'],
]);

it('keeps a package model\'s policy that an earlier run wrote, says on every run that it is not in force, and never plans a second file', function (): void {
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);

    $class = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';
    $source = app(PolicyText::class)->newFile($class, $model, BaseUser::class, $keys);
    $file = $tree->policy('Policies\\Vendor\\Media\\MediaPolicy', $source);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Keep)
        ->and($plans[0]->policy)->toBe($class)
        ->and($plans[0]->file)->toBe($file)
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->add)->toBe([])
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->notInForce)->toBe("not in force: Laravel gives no policy for {$model}")
        ->and($plans[0]->warnings)->toBe([])
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->package)->toBe('acme/media')
        ->and(class_exists($class, false))->toBeFalse();
});

it('adds what such a policy lacks in its file, with the same line', function (): void {
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);

    $class = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';
    $source = app(PolicyText::class)->newFile($class, $model, BaseUser::class, array_diff_key($keys, ['update' => true]));
    $file = $tree->policy('Policies\\Vendor\\Media\\MediaPolicy', $source);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Add)
        ->and($plans[0]->file)->toBe($file)
        ->and($plans[0]->source)->toBe($source)
        ->and($plans[0]->add)->toBe(['update' => "public function update(AuthUser \$authUser, Media \$media): bool\n{\n    return \$authUser->can('{$keys['update']}');\n}"])
        // The file is one a run wrote: it has the alias already, and gets no second import.
        ->and(substr_count((string) $plans[0]->result, "\nuse "))->toBe(substr_count($source, "\nuse "))
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->notInForce)->toBe("not in force: Laravel gives no policy for {$model}")
        ->and($plans[0]->refused)->toBe([])
        ->and(finProtectorLint((string) $plans[0]->result))->toBe('ok')
        ->and(class_exists($class, false))->toBeFalse();
});

it('keeps an app model\'s policy at the target that a replaced policy guess does not reach, with the line and without the hint', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $keys = finProtectorKeysOf($tree, $resource);

    $class = $tree->root.'Policies\\PostPolicy';
    $file = $tree->policy('Policies\\PostPolicy', app(PolicyText::class)->newFile($class, $model, BaseUser::class, $keys));

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Keep)
        ->and($plans[0]->policy)->toBe($class)
        ->and($plans[0]->file)->toBe($file)
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->notInForce)->toBe("not in force: Laravel gives no policy for {$model}")
        ->and($plans[0]->refused)->toBe([])
        ->and(class_exists($class, false))->toBeFalse();
});

it('skips a model whose target file is there and holds another class, and plans no file over it', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');

    $tree->resource($model);

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $class = $tree->root.'Policies\\PostPolicy';

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\SomethingElse', finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class]));

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Skip)
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->add)->toBe([])
        ->and($plans[0]->refused)->toBe(["app/Policies/PostPolicy.php is there and holds no class {$class}"])
        ->and($plans[0]->writes())->toBeFalse();
});

it('reads on a second run what the first run wrote: a package model\'s policy kept with the line that it is not in force, an app model\'s kept with none', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $post = $tree->model('Models\\Post');

    $tree->resource($media);
    $tree->resource($post);

    $first = finProtectorPlans($tree);

    expect(finProtectorActions($first))->toBe([$media => PlanAction::Create, $post => PlanAction::Create]);

    // The applier is another class's. Here each result is put into its file by hand.
    foreach ($first as $plan) {
        $tree->file(substr((string) $plan->file, strlen($tree->path()) + 1), (string) $plan->result);
    }

    // A second run is a new process: a loader that remembers nothing, and a registry that reads again.
    $tree->renewLoader();
    app(PermissionRegistry::class)->forget();

    $second = finProtectorPlans($tree);

    expect(finProtectorActions($second))->toBe([$media => PlanAction::Keep, $post => PlanAction::Keep])
        ->and($second[0]->file)->toBe($first[0]->file)
        ->and($second[0]->notes)->toBe([])
        ->and($second[0]->notInForce)->toBe("not in force: Laravel gives no policy for {$media}")
        ->and($second[1]->file)->toBe($first[1]->file)
        ->and($second[1]->notes)->toBe([])
        ->and($second[1]->notInForce)->toBeNull()
        ->and($second[0]->refused)->toBe([])
        ->and($second[1]->refused)->toBe([]);
});

it('shows why the harness can renew the loader: without it the Gate answers as before the write, and the app model\'s policy reads as not in force', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);

    $first = finProtectorPlans($tree);

    expect(finProtectorActions($first))->toBe([$post => PlanAction::Create]);

    $tree->file(substr((string) $first[0]->file, strlen($tree->path()) + 1), (string) $first[0]->result);

    // No new loader: the one that looked for the policy before it was written still says it is not there.
    app(PermissionRegistry::class)->forget();

    $second = finProtectorPlans($tree);

    expect(finProtectorActions($second))->toBe([$post => PlanAction::Keep])
        ->and($second[0]->notes)->toBe([])
        ->and($second[0]->notInForce)->toBe("not in force: Laravel gives no policy for {$post}");
});

it('adds nothing to a policy that is not in force where it extends a class or uses a trait and its own text lacks a declared method', function (string $heritage, string $trait): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $keys = finProtectorKeysOf($tree, $resource);

    $class = $tree->root.'Policies\\PostPolicy';

    // The base class and the trait each have delete. Neither is read: the policy is not loaded, and loading it is not the planner's to do.
    $tree->policy('Policies\\BasePolicy', finProtectorPolicyCode($tree->root.'Policies\\BasePolicy', finProtectorMethods(['delete' => $keys['delete']]), [User::class]));
    $tree->policy('Policies\\DeletesPosts', str_replace('class DeletesPosts', 'trait DeletesPosts', finProtectorPolicyCode($tree->root.'Policies\\DeletesPosts', finProtectorMethods(['delete' => $keys['delete']]), [User::class])));

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $class,
        $trait.finProtectorMethods(array_diff_key($keys, ['delete' => true])),
        [$model, User::class],
        $heritage,
    ));

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Skip)
        ->and($plans[0]->policy)->toBe($class)
        // The refusal is about the add alone: the plan keeps the policy's file, so a run can still register it.
        ->and($plans[0]->file)->toBe($tree->path('app/Policies/PostPolicy.php'))
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->add)->toBe([])
        ->and($plans[0]->refused)->toBe(["{$class} is not in force and extends a class or uses a trait, so what it inherits cannot be read: nothing is added"])
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->notInForce)->toBe("not in force: Laravel gives no policy for {$model}")
        ->and(class_exists($class, false))->toBeFalse()
        ->and(class_exists($tree->root.'Policies\\BasePolicy', false))->toBeFalse();
})->with([
    'a class that extends another' => ['extends BasePolicy', ''],
    'a class that uses a trait' => ['', "    use DeletesPosts;\n\n"],
]);

it('keeps such a policy where its own text has every declared method, and adds to a plain class that lacks one', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $onPost = $tree->resource($post);
    $onOrder = $tree->resource($order);

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $postKeys = finProtectorKeysOf($tree, $onPost);
    $orderKeys = finProtectorKeysOf($tree, $onOrder);

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods($postKeys), [$post, User::class], 'extends BasePolicy'));
    $tree->policy('Policies\\OrderPolicy', finProtectorPolicyCode($tree->root.'Policies\\OrderPolicy', finProtectorMethods(array_diff_key($orderKeys, ['delete' => true])), [$order, User::class]));

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$post => PlanAction::Keep, $order => PlanAction::Add])
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->notInForce)->toBe("not in force: Laravel gives no policy for {$post}")
        ->and($plans[0]->refused)->toBe([])
        ->and(array_keys($plans[1]->add))->toBe(['delete'])
        ->and($plans[1]->notes)->toBe([])
        ->and($plans[1]->notInForce)->toBe("not in force: Laravel gives no policy for {$order}")
        ->and($plans[1]->refused)->toBe([])
        ->and(finProtectorLint((string) $plans[1]->result))->toBe('ok')
        ->and(class_exists($tree->root.'Policies\\PostPolicy', false))->toBeFalse()
        ->and(class_exists($tree->root.'Policies\\OrderPolicy', false))->toBeFalse();
});

it('plans a package model\'s policy in the app, under Policies\\Vendor and the package\'s name, and says what the console cannot see', function (): void {
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media-library', "Acme{$tree->id}\\MediaLibrary\\", 'Models\\Media');
    $resource = $tree->resource($model);
    $keys = finProtectorEntry($resource, 'desk')->keys;

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Create)
        ->and($plans[0]->policy)->toBe($tree->root.'Policies\\Vendor\\MediaLibrary\\MediaPolicy')
        ->and($plans[0]->file)->toBe($tree->path('app/Policies/Vendor/MediaLibrary/MediaPolicy.php'))
        ->and($plans[0]->package)->toBe('acme/media-library')
        ->and($plans[0]->notes)->toBe(['a policy that only a panel registers is not seen from the console'])
        ->and($plans[0]->warnings)->toBe([])
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->result)->toBe(app(PolicyText::class)->newFile($tree->root.'Policies\\Vendor\\MediaLibrary\\MediaPolicy', $model, BaseUser::class, $keys));
});

it('never plans an edit of a policy that lives in a package: kept where it is complete, skipped with what it lacks where it is not', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $folder = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Folder');
    $onMedia = $tree->resource($media);
    $onFolder = $tree->resource($folder);

    $mediaKeys = finProtectorKeysOf($tree, $onMedia);
    $folderKeys = finProtectorKeysOf($tree, $onFolder);

    $mediaPolicy = "Acme{$tree->id}\\Media\\Policies\\MediaPolicy";
    $folderPolicy = "Acme{$tree->id}\\Media\\Policies\\FolderPolicy";

    $mediaFile = $tree->file('vendor/acme/media/src/Policies/MediaPolicy.php', finProtectorPolicyCode($mediaPolicy, finProtectorMethods($mediaKeys), [User::class]));
    $folderFile = $tree->file('vendor/acme/media/src/Policies/FolderPolicy.php', finProtectorPolicyCode(
        $folderPolicy,
        finProtectorMethods(['viewAny' => $folderKeys['viewAny'], 'view' => 'folder.read', 'create' => $folderKeys['create'], 'update' => $folderKeys['update']]),
        [User::class],
    ));

    Gate::policy($media, $mediaPolicy);
    Gate::policy($folder, $folderPolicy);

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$media => PlanAction::Keep, $folder => PlanAction::Skip])
        ->and($plans[0]->policy)->toBe($mediaPolicy)
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->package)->toBe('acme/media')
        ->and($plans[1]->policy)->toBe($folderPolicy)
        ->and($plans[1]->file)->toBeNull()
        ->and($plans[1]->result)->toBeNull()
        ->and($plans[1]->add)->toBe([])
        ->and($plans[1]->refused)->toBe([])
        ->and($plans[1]->notes)->toBe([
            "policy {$folderPolicy} is in a package (acme/media) and is not edited",
            'it lacks delete, deleteAny',
            "view does not name {$folderKeys['view']}",
        ])
        ->and($plans[1]->writes())->toBeFalse()
        ->and(file_get_contents($mediaFile))->toContain('class MediaPolicy')
        ->and(file_get_contents($folderFile))->not->toContain('deleteAny');
});

it('skips the role model while a panel registers the shipped role policy, and says that policy decides where none is in force', function (): void {
    $tree = HostTree::make();
    $role = finProtectorRoleOnDesk(true);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->model)->toBe($role)
        ->and($plans[0]->action)->toBe(PlanAction::Skip)
        ->and($plans[0]->policy)->toBeNull()
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->add)->toBe([])
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->notes)->toBe(['the shipped role policy decides (registerRolePolicy)']);
});

it('skips the role model with the option on and the host\'s own complete role policy in force, and names that policy', function (): void {
    $tree = HostTree::make();
    $role = finProtectorRoleOnDesk(true);
    $keys = finProtectorKeysOf($tree, RoleResource::class);

    [$class] = finProtectorHostRolePolicy($tree, $role, $keys);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Skip)
        ->and($plans[0]->policy)->toBe($class)
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->add)->toBe([])
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->notes)->toBe(["registerRolePolicy() is on, and {$class} is in force"]);
});

it('skips the role model with the option on and the host\'s own role policy in force, names what that policy lacks, and plans nothing into its file', function (): void {
    $tree = HostTree::make();
    $role = finProtectorRoleOnDesk(true);
    $keys = finProtectorKeysOf($tree, RoleResource::class);

    expect(array_keys($keys))->toContain('update', 'delete');

    [$class, $file] = finProtectorHostRolePolicy($tree, $role, array_diff_key($keys, ['update' => true, 'delete' => true]));

    $before = (string) file_get_contents($file);
    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Skip)
        ->and($plans[0]->policy)->toBe($class)
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->add)->toBe([])
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->notes)->toBe(["registerRolePolicy() is on, and {$class} is in force", 'it lacks update, delete'])
        ->and($plans[0]->writes())->toBeFalse()
        ->and(file_get_contents($file))->toBe($before);
});

it('skips the role model with the option on also where the host\'s own role policy cannot be made', function (): void {
    $tree = HostTree::make();
    $role = finProtectorRoleOnDesk(true);
    $class = $tree->root.'Policies\\RolePolicy';

    $tree->policy('Policies\\RolePolicy', finProtectorPolicyCode(
        $class,
        "    public function __construct()\n    {\n        throw new \\RuntimeException('the ledger is closed');\n    }\n",
    ));

    Gate::policy($role, $class);

    $plans = finProtectorPlans($tree);

    // The option decides before anything Laravel says or fails to say about the model.
    expect($plans)->toHaveCount(1)
        ->and($plans[0]->model)->toBe($role)
        ->and($plans[0]->action)->toBe(PlanAction::Skip)
        ->and($plans[0]->policy)->toBeNull()
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->refused)->toBe([])
        ->and($plans[0]->notes)->toBe(['the shipped role policy decides (registerRolePolicy)']);
});

it('plans the role model like any model with the option off: the host\'s own role policy gets its missing method in place', function (): void {
    $tree = HostTree::make();
    $role = finProtectorRoleOnDesk(false);
    $keys = finProtectorKeysOf($tree, RoleResource::class);

    [$class, $file] = finProtectorHostRolePolicy($tree, $role, array_diff_key($keys, ['update' => true]));

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Add)
        ->and($plans[0]->policy)->toBe($class)
        ->and($plans[0]->file)->toBe($file)
        ->and(array_keys($plans[0]->add))->toBe(['update'])
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->refused)->toBe([])
        ->and(finProtectorLint((string) $plans[0]->result))->toBe('ok');
});

it('plans the role model like any package\'s model with the option off and no policy in force', function (): void {
    $tree = HostTree::make();
    $role = finProtectorRoleOnDesk(false);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->model)->toBe($role)
        ->and($plans[0]->action)->toBe(PlanAction::Create)
        ->and($plans[0]->policy)->toBe($tree->root.'Policies\\Vendor\\LaravelPermission\\RolePolicy')
        ->and($plans[0]->file)->toBe($tree->path('app/Policies/Vendor/LaravelPermission/RolePolicy.php'))
        ->and($plans[0]->package)->toBe('spatie/laravel-permission')
        ->and($plans[0]->notes)->toBe(['a policy that only a panel registers is not seen from the console'])
        ->and(finProtectorLint((string) $plans[0]->result))->toBe('ok');
});

it('skips both of two models whose plans would write one file, also where the run is narrowed to one of them', function (): void {
    $tree = HostTree::make();
    $one = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $other = $tree->packageModel('other/media', "Other{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($one, add: ['before']);
    $tree->resource($other, add: ['before']);

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$one => PlanAction::Skip, $other => PlanAction::Skip]);

    // The reason nothing is written stands first, and what the plan had refused before stays.
    foreach ($plans as $plan) {
        expect($plan->file)->toBeNull()
            ->and($plan->result)->toBeNull()
            ->and($plan->add)->toBe([])
            ->and($plan->refused)->toBe(['2 models would write app/Policies/Vendor/Media/MediaPolicy.php', 'before cannot be a method name'])
            ->and($plan->writes())->toBeFalse();
    }

    expect($plans[0]->package)->toBe('acme/media')
        ->and($plans[1]->package)->toBe('other/media')
        // A name must not hide the other model: narrowed to one of them, a run would write the file for it.
        ->and(finProtectorPlans($tree, [$one]))->toEqual([$plans[0]])
        ->and(finProtectorPlans($tree, [$other]))->toEqual([$plans[1]]);
});

it('ends a resource whose model class does not exist as a skipped plan under the resource\'s class, after the models\' plans', function (): void {
    $tree = HostTree::make();
    $ghost = $tree->resource($tree->root.'Models\\Ghost');
    $post = $tree->model('Models\\Post');

    $tree->resource($post);
    $tree->resource($tree->root.'Models\\Ghost', panel: 'counter');

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(2)
        ->and($plans[0]->model)->toBe($post)
        ->and($plans[1]->model)->toBe($ghost)
        ->and($plans[1]->action)->toBe(PlanAction::Skip)
        ->and($plans[1]->policy)->toBeNull()
        ->and($plans[1]->file)->toBeNull()
        ->and($plans[1]->result)->toBeNull()
        ->and($plans[1]->refused)->toBe(['its model class does not exist'])
        ->and($plans[1]->notes)->toBe([])
        // Narrowed to a model, the run leaves it out. Named itself, it has its plan.
        ->and(finProtectorPlans($tree, [$post]))->toEqual([$plans[0]])
        ->and(finProtectorPlans($tree, [$ghost]))->toEqual([$plans[1]]);
});

it('skips a model whose policy cannot be made, with what was thrown, and throws nothing itself', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post, add: ['before']);
    $tree->resource($order);

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        "    public function __construct()\n    {\n        throw new \\RuntimeException('the ledger is closed');\n    }\n",
    ));

    $plans = finProtectorPlans($tree);

    // The reason the model is skipped stands first, then what its abilities could not be given.
    expect(finProtectorActions($plans))->toBe([$post => PlanAction::Skip, $order => PlanAction::Create])
        ->and($plans[0]->refused)->toBe(['its policy could not be made: the ledger is closed', 'before cannot be a method name'])
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->notes)->toBe([]);
});

it('throws nothing where the Gate cannot be asked what is registered: every model ends as a skipped plan with PHP\'s message', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);

    // A host can bind a Gate of its own. This one gives a policy for every class and cannot list what is registered.
    Gate::swap(new class
    {
        public function getPolicyFor(mixed $class): object
        {
            return new stdClass;
        }
    });

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->model)->toBe($post)
        ->and($plans[0]->action)->toBe(PlanAction::Skip)
        ->and($plans[0]->file)->toBeNull()
        ->and($plans[0]->result)->toBeNull()
        ->and($plans[0]->refused)->toHaveCount(1)
        ->and($plans[0]->refused[0])->toStartWith('could not be planned: Call to undefined method ');
});

it('carries into each plan the class Laravel gave for the model, or null', function (): void {
    $tree = HostTree::make();
    $registered = $tree->model('Models\\Shop\\Order');
    $found = $tree->model('Models\\Post');
    $none = $tree->model('Models\\Blog\\Comment');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($registered, only: ['viewAny']);
    $tree->resource($found, only: ['viewAny']);
    $tree->resource($none, only: ['viewAny']);
    $tree->resource($media, only: ['viewAny']);

    // One policy registered by hand at a place no rule reaches, one where Laravel's naming rule finds it.
    $rules = $tree->root.'Rules\\OrderRules';
    $tree->policy('Rules\\OrderRules', finProtectorPolicyCode($rules, finProtectorMethods(['viewAny' => 'shop.order.viewAny']), [User::class]));
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class]));

    Gate::policy($registered, $rules);

    $plans = finProtectorPlans($tree);
    $gave = [];

    foreach ($plans as $plan) {
        $gave[$plan->model] = $plan->gave;
    }

    expect($gave)->toBe([
        $registered => $rules,
        $found => $tree->root.'Policies\\PostPolicy',
        $none => null,
        $media => null,
    ])
        ->and(finProtectorActions($plans)[$none])->toBe(PlanAction::Create)
        ->and(finProtectorActions($plans)[$media])->toBe(PlanAction::Create);

    // A copy keeps it, and a plan made by hand has none unless it is given one.
    $copy = $plans[0]->with(action: PlanAction::Skip, refused: ['a reason']);

    expect($copy->gave)->toBe($rules)
        ->and($copy->with(gave: null)->gave)->toBeNull()
        ->and((new PolicyPlan('App\\Models\\Post', PlanAction::Keep))->gave)->toBeNull()
        ->and((new PolicyPlan('App\\Models\\Post', PlanAction::Keep, gave: 'App\\Policies\\PostPolicy'))->with(notes: ['a note'])->gave)->toBe('App\\Policies\\PostPolicy');
});

it('makes a copy of a plan with named fields changed, and says whether a plan writes', function (): void {
    $plan = new PolicyPlan('App\\Models\\Post', PlanAction::Add, 'App\\Policies\\PostPolicy', '/srv/app/Policies/PostPolicy.php', add: ['view' => 'text'], notes: ['a note'], source: 'before', result: 'after');

    $skipped = $plan->with(action: PlanAction::Skip, file: null, add: [], result: null, refused: ['a reason']);

    expect($skipped)->not->toBe($plan)
        ->and($skipped->action)->toBe(PlanAction::Skip)
        ->and($skipped->file)->toBeNull()
        ->and($skipped->add)->toBe([])
        ->and($skipped->result)->toBeNull()
        ->and($skipped->refused)->toBe(['a reason'])
        ->and($skipped->model)->toBe('App\\Models\\Post')
        ->and($skipped->policy)->toBe('App\\Policies\\PostPolicy')
        ->and($skipped->notes)->toBe(['a note'])
        ->and($skipped->source)->toBe('before')
        ->and($plan->action)->toBe(PlanAction::Add)
        ->and($plan->result)->toBe('after');

    expect(array_map(static fn (PlanAction $action): bool => $plan->with(action: $action)->writes(), PlanAction::cases()))->toBe([true, true, true, false, false])
        ->and(array_map(static fn (PlanAction $action): string => $action->value, PlanAction::cases()))->toBe(['create', 'add', 'replace', 'keep', 'skip']);
});

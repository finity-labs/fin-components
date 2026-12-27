<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Files\PhpFile;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

/**
 * What a forced run adds to a model's plan: which methods it replaces, what
 * it leaves alone, and what it refuses.
 *
 * A forced run is the one thing in the package that writes over a method a
 * developer wrote, so every test here holds a limit of it. Each plan is made
 * on a host tree, and the tree is the same before and after: the planner
 * reads only.
 */

/**
 * The plans of one run with some models forced, and the proof that the
 * planner wrote nothing.
 *
 * @param  list<string>  $force
 * @param  list<string>|null  $models
 *
 * @return list<PolicyPlan>
 */
function finProtectorForcedPlans(HostTree $tree, array $force, ?array $models = null): array
{
    $before = $tree->hash();
    $plans = app(PolicyPlanner::class)->plan($models, $force);

    expect($tree->hash())->toBe($before, 'the planner changed the tree');

    return $plans;
}

/**
 * The plan of one model in a run that forces that model alone.
 */
function finProtectorForcedPlan(HostTree $tree, string $model): PolicyPlan
{
    $plans = finProtectorForcedPlans($tree, [$model], [$model]);

    expect($plans)->toHaveCount(1);

    return $plans[0];
}

/**
 * The methods a fresh run writes for a model, by method name, with the two
 * type names given.
 *
 * @param  array<string, string>  $keys  ability => key
 *
 * @return array<string, string>
 */
function finProtectorFreshMethods(array $keys, string $userType, string $modelType, string $record): array
{
    $text = app(PolicyText::class);
    $methods = [];

    foreach ($keys as $ability => $key) {
        $methods[(string) $text->methodName($ability)] = $text->method($ability, $key, $userType, $modelType, $record);
    }

    return $methods;
}

/**
 * A policy with the imports of a new file, in a new file's order, and a body
 * written by hand. Once a forced run has replaced every method of it, the
 * result can be compared with the file a run writes whole.
 */
function finProtectorHandWrittenUnderFreshImports(string $class, string $model, string $body): string
{
    $empty = app(PolicyText::class)->newFile($class, $model, BaseUser::class, []);

    expect(substr_count($empty, "{\n}\n"))->toBe(1);

    return str_replace("{\n}\n", "{\n".rtrim($body, "\n")."\n}\n", $empty);
}

/**
 * A policy a developer changed by hand, in a tree of its own: view, UPDATE,
 * delete and deleteAny are written by hand, owns() is a helper, and viewAny
 * and create are exactly what a run writes, put in through the editor as an
 * earlier run would have added them, with the import that run brought. The
 * file is on disk before the first plan is made.
 *
 * @return array{0: HostTree, 1: string, 2: string, 3: array<string, string>, 4: string} the tree, the model, the policy class, the keys and the file's text
 */
function finProtectorHandEdited(string $shape): array
{
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);
    $class = $tree->root.'Policies\\Blog\\PostPolicy';

    $base = "<?php\n\nnamespace {$tree->root}Policies\\Blog;\n\n"
        ."use {$model};\nuse ".User::class.";\nuse ".BaseUser::class." as AuthUser;\n\n"
        ."class PostPolicy\n{\n"
        ."    public const DRAFT = 'draft';\n\n"
        ."    public function view(User \$user, Post \$post): bool\n    {\n        return true;\n    }\n\n"
        ."    // Editors may only touch their own posts.\n"
        ."    /**\n     * A docblock with } and { and the word function in it.\n     */\n"
        ."    #[SomeAttribute(['a' => [1, 2]], name: 'x')]\n"
        ."    final public function UPDATE(User \$editor, Post \$post): bool\n    {\n"
        ."        if (\$post->getKey() === null) {\n            return false;\n        }\n\n"
        ."        return \$editor->can('{$keys['update']}') && \$this->owns(\$post);\n    }\n\n"
        ."    public function delete(User \$user, Post \$post): bool { return false; } // one line, with a comment after it\n\n"
        ."    public function deleteAny(User \$user): bool\n    {\n"
        ."        // Nobody empties the table from here.\n"
        ."        return \$user->can('{$keys['deleteAny']}');\n    }\n\n"
        ."    public function owns(Post \$post): bool\n    {\n        return \$post->exists;\n    }\n"
        ."}\n";

    $base = match ($shape) {
        'LF and four blanks' => $base,
        'CRLF line ends' => str_replace("\n", "\r\n", $base),
        'tabs' => (string) preg_replace_callback('/^(?: {4})+/m', static fn (array $lead): string => str_repeat("\t", intdiv(strlen($lead[0]), 4)), $base),
    };

    // The two methods an earlier run added: the text a forced run generates for them, in the file's own shape.
    $fresh = finProtectorFreshMethods($keys, 'AuthUser', 'Post', 'post');
    $php = PhpFile::read($base);

    expect($php)->toBeInstanceOf(PhpFile::class);

    $php->addMethods($php->find($class), [$fresh['viewAny'], $fresh['create']]);

    $source = $php->result();

    $tree->policy('Policies\\Blog\\PostPolicy', $source);

    return [$tree, $model, $class, $keys, $source];
}

it('replaces the declared methods a developer wrote by hand with the generated ones, keeps what stands above them and every other byte, and names only what it changes', function (string $shape): void {
    [$tree, $model, $class, $keys, $source] = finProtectorHandEdited($shape);

    $plan = finProtectorForcedPlan($tree, $model);
    $fresh = finProtectorFreshMethods($keys, 'AuthUser', 'Post', 'post');
    $changed = ['view', 'update', 'delete', 'deleteAny'];

    expect($plan->action)->toBe(PlanAction::Replace)
        ->and($plan->policy)->toBe($class)
        ->and($plan->file)->toBe($tree->path('app/Policies/Blog/PostPolicy.php'))
        ->and($plan->source)->toBe($source)
        ->and($plan->add)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and($plan->writes())->toBeTrue()
        // Only what changes is named: viewAny and create already are what a run writes.
        ->and(array_keys($plan->replace))->toBe($changed)
        ->and(array_keys($plan->old))->toBe($changed)
        ->and($plan->replace)->toBe(array_intersect_key($fresh, array_flip($changed)))
        ->and($plan->replace['view'])->toBe("public function view(AuthUser \$authUser, Post \$post): bool\n{\n    return \$authUser->can('{$keys['view']}');\n}")
        // Each old text is the method as it stood, from its first modifier to its closing brace.
        ->and($plan->old['update'])->toStartWith('final public function UPDATE(User $editor, Post $post): bool')
        ->and($plan->old['update'])->toEndWith('}')
        ->and($plan->old['update'])->toContain('$this->owns($post);')
        ->and($plan->old['delete'])->toBe('public function delete(User $user, Post $post): bool { return false; }')
        ->and($plan->result)->not->toBe($source)
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');

    $result = (string) $plan->result;
    $before = PhpFile::read($source);
    $after = PhpFile::read($result);
    $beforeMap = $before->find($class);
    $afterMap = $after->find($class);

    // Each replaced method asks for its key and nothing else, and is public under the name Laravel calls.
    foreach ($changed as $name) {
        expect($after->strings($afterMap, $name))->toBe([$keys[$name]])
            ->and($afterMap['methods'][strtolower($name)]['name'])->toBe($name)
            ->and($afterMap['methods'][strtolower($name)]['modifiers'])->toBe(['public']);
    }

    // The comment, the docblock and the attribute are still above update, byte for byte.
    $above = static function (string $text, string $until): string {
        $from = (int) strpos($text, '// Editors may only touch their own posts.');

        return substr($text, $from, (int) strpos($text, $until) - $from);
    };

    expect($above($result, 'public function update('))->toBe($above($source, 'final public function UPDATE('))
        ->toContain('A docblock with } and { and the word function in it.')
        ->toContain("#[SomeAttribute(['a' => [1, 2]], name: 'x')]")
        ->and($result)->toContain('} // one line, with a comment after it');

    // Every method the run did not replace is the source's, byte for byte: the helper, and the two an earlier run wrote.
    foreach (['owns', 'viewAny', 'create'] as $name) {
        expect($after->methodText($afterMap, $name))->toBe($before->methodText($beforeMap, $name));
    }

    // With each new method swapped back for the old one, the result is the source: no other byte moved.
    $restored = $result;

    foreach ($plan->old as $name => $old) {
        $restored = str_replace((string) $after->methodText($afterMap, $name), $old, $restored);
    }

    expect($restored)->toBe($source);
})->with([
    'LF and four blanks',
    'CRLF line ends',
    'tabs',
]);

it('holds the present text of every method it would replace, each found once in the file, and of no other method', function (): void {
    [$tree, $model, , , $source] = finProtectorHandEdited('LF and four blanks');

    $plan = finProtectorForcedPlan($tree, $model);

    expect($plan->old)->not->toBe([])
        ->and(array_keys($plan->old))->toBe(array_keys($plan->replace));

    foreach ($plan->old as $name => $old) {
        expect(substr_count($source, $old))->toBe(1, $name)
            ->and($old)->not->toBe($plan->replace[$name]);
    }
});

it('forces only the models that are named: a model that is not named is planned as in any run', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $onPost = $tree->resource($post);
    $onOrder = $tree->resource($order);
    $postKeys = finProtectorKeysOf($tree, $onPost);
    $orderKeys = finProtectorKeysOf($tree, $onOrder);

    // Both policies are written by hand: every method answers with false.
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', str_replace('$user->can(', 'false && $user->can(', finProtectorMethods($postKeys)), [User::class]));
    $tree->policy('Policies\\OrderPolicy', finProtectorPolicyCode($tree->root.'Policies\\OrderPolicy', str_replace('$user->can(', 'false && $user->can(', finProtectorMethods($orderKeys)), [User::class]));

    $ordinary = finProtectorPlans($tree);
    $forced = finProtectorForcedPlans($tree, ['\\'.strtolower($order)]);

    expect(finProtectorActions($ordinary))->toBe([$post => PlanAction::Keep, $order => PlanAction::Keep])
        ->and(finProtectorActions($forced))->toBe([$post => PlanAction::Keep, $order => PlanAction::Replace])
        ->and($forced[0])->toEqual($ordinary[0])
        ->and($forced[0]->replace)->toBe([])
        ->and($forced[0]->old)->toBe([])
        ->and(array_keys($forced[1]->replace))->toBe(array_keys($orderKeys))
        // No name forced: the run is an ordinary one.
        ->and(finProtectorForcedPlans($tree, []))->toEqual($ordinary);
});

it('replaces and adds in one pass: a forced model that also lacks a method gets one result with both', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view', 'update'], add: ['publish']);
    $keys = finProtectorKeysOf($tree, $resource);

    // Written by hand under the imports of a new file: the acting user is named $user here.
    $source = finProtectorHandWrittenUnderFreshImports(
        $tree->root.'Policies\\PostPolicy',
        $model,
        "    public function viewAny(AuthUser \$user): bool\n    {\n        return true;\n    }\n\n"
        ."    public function update(AuthUser \$user, Post \$post): bool\n    {\n        return \$post->exists && \$user->can('{$keys['update']}');\n    }\n",
    );

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorForcedPlan($tree, $model);
    $fresh = finProtectorFreshMethods($keys, 'AuthUser', 'Post', 'post');

    expect($plan->action)->toBe(PlanAction::Replace)
        ->and($plan->replace)->toBe(['viewAny' => $fresh['viewAny'], 'update' => $fresh['update']])
        ->and(array_keys($plan->old))->toBe(['viewAny', 'update'])
        ->and($plan->add)->toBe(['view' => $fresh['view'], 'publish' => $fresh['publish']])
        ->and($plan->refused)->toBe([])
        ->and($plan->result)->toBe(app(PolicyText::class)->newFile($tree->root.'Policies\\PostPolicy', $model, BaseUser::class, [
            'viewAny' => $keys['viewAny'],
            'update' => $keys['update'],
            'view' => $keys['view'],
            'publish' => $keys['publish'],
        ]))
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');
});

it('replaces nothing the class only inherits or takes from a trait, and says which methods those are', function (string $heritage, string $trait): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);

    // Every declared method comes from the base class or from the trait, and each is written by hand there.
    $inherited = str_replace('$user->can(', 'true || $user->can(', finProtectorMethods($keys));

    $tree->policy('Policies\\BasePolicy', finProtectorPolicyCode($tree->root.'Policies\\BasePolicy', $inherited, [User::class]));
    $tree->policy('Policies\\ChecksPosts', str_replace('class ChecksPosts', 'trait ChecksPosts', finProtectorPolicyCode($tree->root.'Policies\\ChecksPosts', $inherited, [User::class])));

    $source = finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', $trait."    public function owns(Post \$post): bool\n    {\n        return true;\n    }\n", [$model, User::class], $heritage);
    $file = $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorForcedPlan($tree, $model);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->file)->toBe($file)
        ->and($plan->replace)->toBe([])
        ->and($plan->old)->toBe([])
        ->and($plan->add)->toBe([])
        ->and($plan->result)->toBeNull()
        ->and($plan->refused)->toBe([])
        ->and($plan->notes)->toBe([
            'viewAny, view, create, update, delete, deleteAny are inherited and not replaced',
            'nothing to replace',
        ])
        ->and(file_get_contents($tree->path('app/Policies/BasePolicy.php')))->toContain('true || $user->can(');
})->with([
    'a base class' => ['extends BasePolicy', ''],
    'a trait' => ['', "    use ChecksPosts;\n\n"],
]);

it('says of one inherited method that it is inherited, and still replaces the methods the file writes itself', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view', 'update']);
    $keys = finProtectorKeysOf($tree, $resource);

    $tree->policy('Policies\\BasePolicy', finProtectorPolicyCode($tree->root.'Policies\\BasePolicy', "    public function update(User \$user): bool\n    {\n        return \$user->can('{$keys['update']}');\n    }\n", [User::class]));
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        str_replace('$user->can(', 'false && $user->can(', finProtectorMethods(['viewAny' => $keys['viewAny'], 'view' => $keys['view']])),
        [$model, User::class],
        'extends BasePolicy',
    ));

    $plan = finProtectorForcedPlan($tree, $model);

    expect($plan->action)->toBe(PlanAction::Replace)
        ->and(array_keys($plan->replace))->toBe(['viewAny', 'view'])
        ->and($plan->notes)->toBe(['update is inherited and not replaced'])
        ->and($plan->refused)->toBe([])
        ->and($plan->result)->not->toContain('public function update(');
});

it('refuses a method that implements an interface\'s method or overrides its parent\'s, still replaces the others, and leaves an overriding method alone that already is the generated one', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);
    $fresh = finProtectorFreshMethods($keys, 'AuthUser', 'Post', 'post');

    $base = $tree->root.'Policies\\BasePolicy';
    $contract = $tree->root.'Policies\\ChecksPosts';
    $class = $tree->root.'Policies\\PostPolicy';

    $tree->policy('Policies\\ChecksPosts', "<?php\n\nnamespace {$tree->root}Policies;\n\nuse {$model};\nuse ".User::class.";\n\ninterface ChecksPosts\n{\n    public function view(User \$user, Post \$post): bool;\n}\n");
    $tree->policy('Policies\\BasePolicy', finProtectorPolicyCode(
        $base,
        "    public function update(User \$user, Post \$post): bool\n    {\n        return false;\n    }\n\n"
        ."    public function create(User \$user): bool\n    {\n        return false;\n    }\n",
        [$model, User::class],
    ));

    // view and update are written by hand and have a prototype. create has one too and already is what a run writes. The rest are the file's own, written by hand.
    $source = finProtectorPolicyCode(
        $class,
        "    public function viewAny(User \$user): bool\n    {\n        return true;\n    }\n\n"
        ."    public function view(User \$user, Post \$post): bool\n    {\n        return false;\n    }\n\n"
        .finProtectorIndented($fresh['create'])."\n\n"
        ."    public function update(User \$user, Post \$post): bool\n    {\n        return \$post->exists;\n    }\n\n"
        ."    public function delete(User \$user, Post \$post): bool\n    {\n        return false;\n    }\n\n"
        ."    public function deleteAny(User \$user): bool\n    {\n        return \$user->can('{$keys['deleteAny']}') && true;\n    }\n",
        [$model, User::class, BaseUser::class.' as AuthUser'],
        'extends BasePolicy implements ChecksPosts',
    );

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorForcedPlan($tree, $model);

    expect($plan->action)->toBe(PlanAction::Replace)
        ->and($plan->replace)->toBe(['viewAny' => $fresh['viewAny'], 'delete' => $fresh['delete'], 'deleteAny' => $fresh['deleteAny']])
        ->and($plan->replace['viewAny'])->toStartWith('public function viewAny(AuthUser $authUser): bool')
        ->and(array_keys($plan->old))->toBe(['viewAny', 'delete', 'deleteAny'])
        ->and($plan->refused)->toBe([
            "view overrides {$contract}::view and is not replaced",
            "update overrides {$base}::update and is not replaced",
        ])
        // What a refused method does not check is still reported. What a replaced one did not check is not: it checks it now.
        ->and($plan->notes)->toBe([
            "view does not name {$keys['view']}",
            "update does not name {$keys['update']}",
        ])
        ->and($plan->result)->toContain("    public function view(User \$user, Post \$post): bool\n    {\n        return false;\n    }")
        ->and($plan->result)->toContain("    public function update(User \$user, Post \$post): bool\n    {\n        return \$post->exists;\n    }")
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');
});

it('puts what a forced run refuses ahead of what the abilities themselves refuse', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny'], add: ['before']);
    $keys = finProtectorKeysOf($tree, $resource);
    $base = $tree->root.'Policies\\BasePolicy';

    $tree->policy('Policies\\BasePolicy', finProtectorPolicyCode($base, finProtectorMethods(['viewAny' => $keys['viewAny']]), [User::class]));

    // The one method the file writes overrides its parent's and is written by hand. The ability before can have no method.
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        "    public function viewAny(User \$user): bool\n    {\n        return true;\n    }\n",
        [User::class],
        'extends BasePolicy',
    ));

    $plan = finProtectorForcedPlan($tree, $model);

    expect($plan->replace)->toBe([])
        ->and($plan->writes())->toBeFalse()
        ->and($plan->refused)->toBe([
            "viewAny overrides {$base}::viewAny and is not replaced",
            'before cannot be a method name',
        ]);
});

it('creates the policy of a forced model that has none, as any run does, and says that nothing was there to replace', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');

    $tree->resource($model);

    $ordinary = finProtectorPlanFor($tree, $model);
    $forced = finProtectorForcedPlan($tree, $model);

    expect($ordinary->action)->toBe(PlanAction::Create)
        ->and($ordinary->notes)->toBe([])
        ->and($forced->action)->toBe(PlanAction::Create)
        ->and($forced->notes)->toBe(['nothing to replace'])
        ->and($forced->replace)->toBe([])
        ->and($forced->old)->toBe([])
        ->and($forced->with(notes: []))->toEqual($ordinary);
});

it('edits nothing in a package\'s policy for a forced model: the plan is the one of any run, with no file', function (): void {
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);

    $policy = "Acme{$tree->id}\\Media\\Policies\\MediaPolicy";
    $file = $tree->file('vendor/acme/media/src/Policies/MediaPolicy.php', finProtectorPolicyCode(
        $policy,
        str_replace('$user->can(', 'false && $user->can(', finProtectorMethods(array_slice($keys, 0, 4, true))),
        [User::class],
    ));

    Gate::policy($model, $policy);

    $ordinary = finProtectorPlanFor($tree, $model);
    $forced = finProtectorForcedPlan($tree, $model);

    expect($forced)->toEqual($ordinary)
        ->and($forced->action)->toBe(PlanAction::Skip)
        ->and($forced->policy)->toBe($policy)
        ->and($forced->file)->toBeNull()
        ->and($forced->result)->toBeNull()
        ->and($forced->replace)->toBe([])
        ->and($forced->old)->toBe([])
        ->and($forced->notes[0])->toBe("policy {$policy} is in a package (acme/media) and is not edited")
        ->and(file_get_contents($file))->toContain('false && $user->can(');
});

it('skips the forced role model while a panel registers the shipped role policy, and leaves the host\'s own role policy as it is', function (): void {
    $tree = HostTree::make();

    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy(true));

    app(PermissionRegistry::class)->forget();

    $role = app(PermissionRegistrar::class)->getRoleClass();
    $class = $tree->root.'Policies\\RolePolicy';
    $source = finProtectorPolicyCode($class, str_replace('$user->can(', 'false && $user->can(', finProtectorMethods(['viewAny' => 'role.viewAny', 'view' => 'role.view'])), [User::class]);
    $file = $tree->policy('Policies\\RolePolicy', $source);

    Gate::policy($role, $class);

    $ordinary = finProtectorPlanFor($tree, $role);
    $forced = finProtectorForcedPlan($tree, $role);

    expect($forced)->toEqual($ordinary)
        ->and($forced->action)->toBe(PlanAction::Skip)
        ->and($forced->policy)->toBe($class)
        ->and($forced->file)->toBeNull()
        ->and($forced->replace)->toBe([])
        ->and($forced->old)->toBe([])
        ->and($forced->notes[0])->toBe("registerRolePolicy() is on, and {$class} is in force")
        ->and(file_get_contents($file))->toBe($source);
});

it('keeps a forced policy whose methods already are the generated ones, and names none of them', function (string $shape): void {
    [$tree, $model, $class] = finProtectorHandEdited($shape);

    $first = finProtectorForcedPlan($tree, $model);

    expect($first->action)->toBe(PlanAction::Replace);

    // The first forced run, applied by hand. The class is loaded from this file already, and its methods keep their names.
    file_put_contents((string) $first->file, (string) $first->result);

    $again = finProtectorForcedPlan($tree, $model);

    expect($again->action)->toBe(PlanAction::Keep)
        ->and($again->policy)->toBe($class)
        ->and($again->file)->toBe($first->file)
        ->and($again->source)->toBe($first->result)
        ->and($again->result)->toBeNull()
        ->and($again->replace)->toBe([])
        ->and($again->old)->toBe([])
        ->and($again->add)->toBe([])
        ->and($again->refused)->toBe([])
        ->and($again->notes)->toBe(['its methods are the generated ones already'])
        ->and($again->writes())->toBeFalse();
})->with([
    'LF and four blanks',
    'CRLF line ends',
]);

it('keeps a policy an ordinary run wrote whole when it is forced, and names none of its methods', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');

    $tree->resource($model, add: ['mark-paid']);

    $created = finProtectorPlanFor($tree, $model);

    expect($created->action)->toBe(PlanAction::Create);

    file_put_contents($tree->policy('Policies\\Blog\\PostPolicy', ''), (string) $created->result);

    // A forced run is a new process: a loader that remembers nothing, and a registry that reads again.
    $tree->renewLoader();
    app(PermissionRegistry::class)->forget();

    $forced = finProtectorForcedPlan($tree, $model);

    expect($forced->action)->toBe(PlanAction::Keep)
        ->and($forced->file)->toBe($created->file)
        ->and($forced->replace)->toBe([])
        ->and($forced->old)->toBe([])
        ->and($forced->add)->toBe([])
        ->and($forced->refused)->toBe([])
        ->and($forced->notes)->toBe(['its methods are the generated ones already']);
});

it('replaces a method that differs from the generated one in any way, however small', function (string $case): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);
    $class = $tree->root.'Policies\\PostPolicy';

    $written = app(PolicyText::class)->newFile($class, $model, BaseUser::class, $keys);
    $update = "    public function update(AuthUser \$authUser, Post \$post): bool\n    {\n        return \$authUser->can('{$keys['update']}');\n    }";

    expect(substr_count($written, $update))->toBe(1);

    $source = str_replace($update, match ($case) {
        'a blank' => str_replace('return $authUser', 'return  $authUser', $update),
        'the acting user named $user' => str_replace('$authUser', '$user', $update),
        'the base user class written in full' => str_replace('AuthUser $authUser', '\\'.BaseUser::class.' $authUser', $update),
        'a comment inside it' => str_replace("    {\n", "    {\n        // checked by hand\n", $update),
        'the case of its name' => str_replace('function update(', 'function Update(', $update),
        'protected' => str_replace('public function', 'protected function', $update),
        'private' => str_replace('public function', 'private function', $update),
    }, $written);

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorForcedPlan($tree, $model);

    expect($plan->action)->toBe(PlanAction::Replace)
        ->and(array_keys($plan->replace))->toBe(['update'])
        ->and(array_keys($plan->old))->toBe(['update'])
        ->and($plan->refused)->toBe([])
        // A method that was not public is public once it is replaced, so nothing is left to report.
        ->and($plan->notes)->toBe([])
        // The result is the file a run writes whole: the method is the generated one, and public.
        ->and($plan->result)->toBe($written);
})->with([
    'a blank',
    'the acting user named $user',
    'the base user class written in full',
    'a comment inside it',
    'the case of its name',
    'protected',
    'private',
]);

it('reports a method that is not public where the model is not forced, and replaces it with a public one where it is', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);
    $class = $tree->root.'Policies\\PostPolicy';

    $written = app(PolicyText::class)->newFile($class, $model, BaseUser::class, $keys);
    $source = str_replace('public function update(', 'private function update(', $written);

    $tree->policy('Policies\\PostPolicy', $source);

    $ordinary = finProtectorPlanFor($tree, $model);
    $forced = finProtectorForcedPlan($tree, $model);
    $after = PhpFile::read((string) $forced->result);

    expect($ordinary->action)->toBe(PlanAction::Keep)
        ->and($ordinary->notes)->toBe(['update is not public, so Laravel cannot call it'])
        ->and($forced->action)->toBe(PlanAction::Replace)
        ->and(array_keys($forced->replace))->toBe(['update'])
        ->and($forced->old['update'])->toStartWith('private function update(')
        ->and($after->find($class)['methods']['update']['public'])->toBeTrue();
});

it('writes a replaced method as AuthUser $authUser, under the name the file has for the base user class, else under the alias, else in full', function (string $case): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $member = $tree->userModel('Models\\User');

    config()->set('auth.providers.users.model', $member);

    // The file lacks the method of one ability, so the pass adds one too.
    $resource = $tree->resource($model, add: ['publish']);
    $keys = finProtectorKeysOf($tree, $resource);
    $own = array_diff_key($keys, ['publish' => true]);
    $class = $tree->root.'Policies\\PostPolicy';
    $base = BaseUser::class;

    // What the file's own methods write for the user, what the file imports, what a replaced method is typed with, and the import it brings.
    [$parameters, $imports, $type, $import] = match ($case) {
        'the base class under another alias' => ['Authenticatable $user', [$model, $base.' as Authenticatable'], 'Authenticatable', null],
        'the base class under its own short name' => ['User $user', [$model, $base], 'User', null],
        'the alias taken by another class' => ['AuthUser $user', [$model, $member.' as AuthUser'], '\\'.$base, null],
        'the panel\'s own user class, and no name for the base class' => ['User $user', [$model, $member], 'AuthUser', $base.' as AuthUser'],
        'the panel\'s own user class under an alias' => ['Member $user', [$model, $member.' as Member'], 'AuthUser', $base.' as AuthUser'],
    };

    $source = finProtectorPolicyCode($class, finProtectorMethods($own, $parameters), $imports);

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorForcedPlan($tree, $model);
    $fresh = finProtectorFreshMethods($keys, $type, 'Post', 'post');

    expect($plan->action)->toBe(PlanAction::Replace)
        ->and($plan->replace)->toBe(array_diff_key($fresh, ['publish' => true]))
        ->and($plan->replace['update'])->toBe("public function update({$type} \$authUser, Post \$post): bool\n{\n    return \$authUser->can('{$keys['update']}');\n}")
        // The method added in the same pass is written as the replaced ones.
        ->and($plan->add)->toBe(['publish' => $fresh['publish']])
        ->and($plan->add['publish'])->toStartWith("public function publish({$type} \$authUser, ")
        ->and(array_keys($plan->old))->toBe(array_keys($own))
        ->and($plan->refused)->toBe([])
        // Every method of the file is the generated one now: none names the acting user $user any more.
        ->and($plan->result)->not->toContain('$user')
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');

    if ($import === null) {
        expect(substr_count((string) $plan->result, "\nuse "))->toBe(substr_count($source, "\nuse "));
    } else {
        expect($plan->result)->toContain("\nuse {$import};\n")
            ->and(substr_count((string) $plan->result, "\nuse "))->toBe(substr_count($source, "\nuse ") + 1);
    }
})->with([
    'the base class under another alias',
    'the base class under its own short name',
    'the alias taken by another class',
    'the panel\'s own user class, and no name for the base class',
    'the panel\'s own user class under an alias',
]);

it('leaves the methods of a policy a host keeps by hand as AuthUser $authUser alone when it is forced, for they are the generated ones already', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Mail\\SentEmail');
    $resource = $tree->resource($model, only: ['viewAny', 'view'], add: ['resend']);
    $keys = finProtectorKeysOf($tree, $resource);
    $class = $tree->root.'Policies\\Mail\\SentEmailPolicy';

    // Written by hand, and by chance in the very form a run writes: the base user class under the alias, and the variable.
    $source = "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$tree->root}Policies\\Mail;\n\n"
        ."use {$model};\nuse Illuminate\\Auth\\Access\\HandlesAuthorization;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\n"
        ."class SentEmailPolicy\n{\n    use HandlesAuthorization;\n\n"
        ."    public function viewAny(AuthUser \$authUser): bool\n    {\n        return \$authUser->can('{$keys['viewAny']}');\n    }\n\n"
        ."    public function view(AuthUser \$authUser, SentEmail \$sentEmail): bool\n    {\n        return \$authUser->can('{$keys['view']}');\n    }\n\n"
        ."}\n";

    $tree->policy('Policies\\Mail\\SentEmailPolicy', $source);

    $plan = finProtectorForcedPlan($tree, $model);

    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->replace)->toBe([])
        ->and($plan->old)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and($plan->notes)->toBe(['its methods are the generated ones already'])
        ->and($plan->add)->toBe(['resend' => "public function resend(AuthUser \$authUser, ?SentEmail \$sentEmail = null): bool\n{\n    return \$authUser->can('{$keys['resend']}');\n}"])
        ->and($plan->result)->toStartWith(substr($source, 0, -3))
        ->and(substr_count((string) $plan->result, "\nuse "))->toBe(substr_count($source, "\nuse "));

    // The same two methods with the acting user named $user are not the generated ones, and a forced run replaces them.
    $tree->policy('Policies\\Mail\\SentEmailPolicy', str_replace('$authUser', '$user', $source));

    $renamed = finProtectorForcedPlan($tree, $model);

    expect($renamed->action)->toBe(PlanAction::Replace)
        ->and(array_keys($renamed->replace))->toBe(['viewAny', 'view'])
        ->and($renamed->replace['view'])->toBe("public function view(AuthUser \$authUser, SentEmail \$sentEmail): bool\n{\n    return \$authUser->can('{$keys['view']}');\n}")
        ->and($renamed->notes)->toBe([]);
});

it('names a method that lacks the import its type needs: written in full it gets the alias with its import, written with the alias bare it gets the full name', function (string $case): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);
    $keys = finProtectorKeysOf($tree, $resource);
    $class = $tree->root.'Policies\\PostPolicy';
    $user = BaseUser::class;

    // The methods a run writes, in a file that does not import the base user class.
    [$written, $type, $imports] = match ($case) {
        'the base user class written in full' => ['\\'.$user, 'AuthUser', 1],
        // Bare and not imported, the name means a class of the policy's own namespace: an import would change what the file's other code means.
        'the alias written bare' => ['AuthUser', '\\'.$user, 0],
    };

    $source = finProtectorPolicyCode($class, implode("\n\n", array_map(finProtectorIndented(...), finProtectorFreshMethods($keys, $written, 'Post', 'post')))."\n", [$model]);

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorForcedPlan($tree, $model);

    expect($plan->action)->toBe(PlanAction::Replace)
        ->and($plan->replace)->toBe(finProtectorFreshMethods($keys, $type, 'Post', 'post'))
        ->and(array_keys($plan->old))->toBe(array_keys($keys))
        ->and(substr_count((string) $plan->result, "\nuse {$user} as AuthUser;\n"))->toBe($imports)
        ->and(substr_count((string) $plan->result, "\nuse "))->toBe(substr_count($source, "\nuse ") + $imports)
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');
})->with([
    'the base user class written in full',
    'the alias written bare',
]);

it('types the replaced and the added methods of a model on two panels so that a user of each panel gets a boolean, where the old text was a TypeError for one of them', function (): void {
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
    $source = finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        finProtectorMethods(array_diff_key($keys, ['publish' => true]), 'Clerk $user'),
        [$clerk, $model],
    );

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorForcedPlan($tree, $model);
    $fresh = finProtectorFreshMethods($keys, 'AuthUser', 'Post', 'post');

    expect($plan->action)->toBe(PlanAction::Replace)
        ->and($plan->replace)->toBe(array_diff_key($fresh, ['publish' => true]))
        // The method added in the same pass is typed as the replaced ones are.
        ->and($plan->add)->toBe(['publish' => $fresh['publish']])
        ->and($plan->add['publish'])->toStartWith('public function publish(AuthUser $authUser, ?Post $post = null): bool')
        ->and($plan->result)->toContain("\nuse ".BaseUser::class." as AuthUser;\n")
        ->and($plan->result)->not->toContain('Clerk $user')
        ->and(finProtectorLint((string) $plan->result))->toBe('ok');

    // The policy's own class is loaded already, so each text is loaded under a name used once.
    $load = function (string $text, string $suffix) use ($tree): object {
        $name = 'PostPolicy'.ucfirst($tree->id).$suffix;

        $tree->policy('Policies\\'.$name, str_replace('class PostPolicy', 'class '.$name, $text));

        $class = $tree->root.'Policies\\'.$name;

        return new $class;
    };

    $written = $load((string) $plan->result, 'Forced');

    expect($written->viewAny(new $clerk(['id' => 1])))->toBeFalse()
        ->and($written->viewAny(new $agent(['id' => 2])))->toBeFalse()
        ->and($written->update(new $agent(['id' => 2]), new $model))->toBeFalse()
        ->and($written->publish(new $clerk(['id' => 1])))->toBeFalse()
        ->and($written->publish(new $agent(['id' => 2]), new $model))->toBeFalse();

    $old = $load($source, 'Old');

    expect($old->viewAny(new $clerk(['id' => 1])))->toBeFalse()
        ->and(fn () => $old->viewAny(new $agent(['id' => 2])))->toThrow(TypeError::class);
});

it('writes an added method as a fresh run writes it where a forced model has nothing replaced', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny'], add: ['publish']);
    $keys = finProtectorKeysOf($tree, $resource);
    $base = $tree->root.'Policies\\BasePolicy';

    $tree->policy('Policies\\BasePolicy', finProtectorPolicyCode($base, finProtectorMethods(['viewAny' => $keys['viewAny']]), [User::class]));

    // The one declared method the file writes overrides its parent's, so a forced run refuses it and replaces nothing.
    // It takes the panel's own user class, and the file has no name for the base user class.
    $source = finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        "    public function viewAny(User \$user): bool\n    {\n        return parent::viewAny(\$user) && \$user->can('{$keys['viewAny']}');\n    }\n",
        [$model, User::class],
        'extends BasePolicy',
    );

    $tree->policy('Policies\\PostPolicy', $source);

    $ordinary = finProtectorPlanFor($tree, $model);
    $forced = finProtectorForcedPlan($tree, $model);

    expect($ordinary->action)->toBe(PlanAction::Add)
        ->and($forced->action)->toBe(PlanAction::Add)
        ->and($forced->replace)->toBe([])
        ->and($forced->old)->toBe([])
        // The file's own method says User $user. The added one is the generated one all the same, with the import it needs.
        ->and($forced->add)->toBe(['publish' => "public function publish(AuthUser \$authUser, ?Post \$post = null): bool\n{\n    return \$authUser->can('{$keys['publish']}');\n}"])
        ->and($forced->add)->toBe($ordinary->add)
        ->and($forced->result)->toBe($ordinary->result)
        ->and($forced->result)->toContain('use '.User::class.";\nuse ".BaseUser::class." as AuthUser;\n")
        ->and($forced->result)->toContain("    public function viewAny(User \$user): bool\n")
        ->and(finProtectorLint((string) $forced->result))->toBe('ok')
        ->and($forced->refused)->toBe(["viewAny overrides {$base}::viewAny and is not replaced"])
        ->and($forced->notes)->toBe(['nothing to replace']);
});

it('refuses to replace a method of a class that is on disk, not loaded, and extends or implements another, and does not load it', function (string $heritage): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view', 'update']);

    // No guess reaches the file at the target, so the policy is written and not in force.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $keys = finProtectorKeysOf($tree, $resource);
    $class = $tree->root.'Policies\\PostPolicy';
    $fresh = finProtectorFreshMethods($keys, 'AuthUser', 'Post', 'post');

    // viewAny already is what a run writes. view and update are written by hand.
    $source = finProtectorPolicyCode(
        $class,
        finProtectorIndented($fresh['viewAny'])."\n\n"
        ."    public function view(User \$user, Post \$post): bool\n    {\n        return true;\n    }\n\n"
        ."    public function update(User \$user, Post \$post): bool\n    {\n        return \$post->exists && \$user->can('{$keys['update']}');\n    }\n",
        [$model, User::class, BaseUser::class.' as AuthUser'],
        $heritage,
    );

    $file = $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorForcedPlan($tree, $model);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->policy)->toBe($class)
        ->and($plan->file)->toBe($file)
        ->and($plan->replace)->toBe([])
        ->and($plan->old)->toBe([])
        ->and($plan->result)->toBeNull()
        ->and($plan->refused)->toBe([
            "view is not replaced: {$class} extends or implements another class and is not loaded",
            "update is not replaced: {$class} extends or implements another class and is not loaded",
        ])
        ->and($plan->notes)->toBe([
            "view does not name {$keys['view']}",
            'nothing to replace',
        ])
        ->and($plan->notInForce)->toBe("not in force: Laravel gives no policy for {$model}")
        ->and(class_exists($class, false))->toBeFalse()
        ->and(class_exists($tree->root.'Policies\\BasePolicy', false))->toBeFalse()
        ->and(interface_exists($tree->root.'Policies\\ChecksPosts', false))->toBeFalse();
})->with([
    'a class that extends another' => ['extends BasePolicy'],
    'a class that implements an interface' => ['implements ChecksPosts'],
]);

it('replaces the methods of a plain class that is on disk and not in force, and says so', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view']);

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $keys = finProtectorKeysOf($tree, $resource);
    $class = $tree->root.'Policies\\PostPolicy';

    $tree->policy('Policies\\PostPolicy', finProtectorHandWrittenUnderFreshImports($class, $model, str_replace('$user->can(', 'true || $user->can(', finProtectorMethods($keys, 'AuthUser $user'))));

    $plan = finProtectorForcedPlan($tree, $model);

    expect($plan->action)->toBe(PlanAction::Replace)
        ->and(array_keys($plan->replace))->toBe(['viewAny', 'view'])
        ->and($plan->refused)->toBe([])
        ->and($plan->notes)->toBe([])
        ->and($plan->notInForce)->toBe("not in force: Laravel gives no policy for {$model}")
        ->and($plan->result)->toBe(app(PolicyText::class)->newFile($class, $model, BaseUser::class, $keys))
        ->and(class_exists($class, false))->toBeFalse();
});

it('leaves the refusal of a class that cannot be read whole as it is for a forced model', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $keys = finProtectorKeysOf($tree, $resource);
    $class = $tree->root.'Policies\\PostPolicy';

    // Not in force, extends another class, and its own text lacks delete: nothing is added, and nothing is replaced either.
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $class,
        str_replace('$user->can(', 'true || $user->can(', finProtectorMethods(array_diff_key($keys, ['delete' => true]))),
        [$model, User::class],
        'extends BasePolicy',
    ));

    $ordinary = finProtectorPlanFor($tree, $model);
    $forced = finProtectorForcedPlan($tree, $model);

    expect($forced)->toEqual($ordinary)
        ->and($forced->action)->toBe(PlanAction::Skip)
        ->and($forced->replace)->toBe([])
        ->and($forced->refused)->toBe(["{$class} is not in force and extends a class or uses a trait, so what it inherits cannot be read: nothing is added"])
        ->and(class_exists($class, false))->toBeFalse();
});

it('skips a forced model whose policy file cannot be read, with the reason, where an ordinary run keeps it', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view']);
    $keys = finProtectorKeysOf($tree, $resource);
    $class = $tree->root.'Policies\\PostPolicy';

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($class, finProtectorMethods($keys), [User::class]));

    // Laravel loads the policy as it stands. Then the file changes under the class.
    expect(class_exists($class))->toBeTrue();

    $now = "<?php\n\nnamespace {$tree->root}Policies;\n\nclass PostPolicy\n{\n    public function viewAny(\n}\n";

    $tree->policy('Policies\\PostPolicy', $now);

    $ordinary = finProtectorPlanFor($tree, $model);
    $forced = finProtectorForcedPlan($tree, $model);

    expect($ordinary->action)->toBe(PlanAction::Keep)
        ->and($forced->action)->toBe(PlanAction::Skip)
        ->and($forced->policy)->toBe($class)
        ->and($forced->file)->toBeNull()
        ->and($forced->result)->toBeNull()
        ->and($forced->replace)->toBe([])
        ->and($forced->refused)->toBe(['app/Policies/PostPolicy.php '.PhpFile::read($now)]);
});

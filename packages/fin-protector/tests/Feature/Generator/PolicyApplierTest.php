<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Generator\PolicyApplier;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;

/**
 * A plan applied: its result written through the safe write path, or the
 * plan handed back as skipped with the reason in words.
 *
 * Between the plan and the write the ground can move: a file is edited, a
 * file appears, a class turns out to be loaded from elsewhere. Each of
 * those is refused, the file is left as it is, and nothing is thrown.
 */

/**
 * A tree with one model whose policy lacks two methods, and the plan that
 * adds them.
 *
 * @return array{0: HostTree, 1: PolicyPlan, 2: string} the tree, the plan and the policy file's text
 */
function finProtectorAddPlan(): array
{
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view', 'update', 'delete']);
    $keys = finProtectorKeysOf($tree, $resource);

    $source = finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => $keys['viewAny'], 'view' => $keys['view']]), [User::class]);

    $tree->policy('Policies\\PostPolicy', $source);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Add)
        ->and(array_keys($plan->add))->toBe(['update', 'delete']);

    return [$tree, $plan, $source];
}

/**
 * A tree with one model that has no policy, and the plan that creates one.
 *
 * @return array{0: HostTree, 1: PolicyPlan}
 */
function finProtectorCreatePlan(): array
{
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');

    $tree->resource($model);

    $plan = finProtectorPlanFor($tree, $model);

    expect($plan->action)->toBe(PlanAction::Create)
        ->and($plan->file)->toBe($tree->path('app/Policies/Blog/PostPolicy.php'));

    return [$tree, $plan];
}

it('writes a new policy with the plan\'s result, byte for byte, and hands the plan back', function (): void {
    [$tree, $plan] = finProtectorCreatePlan();

    expect(file_exists((string) $plan->file))->toBeFalse();

    $applied = app(PolicyApplier::class)->apply($plan);

    expect($applied)->toBe($plan)
        ->and(file_get_contents((string) $plan->file))->toBe($plan->result)
        // Nothing but the file and its folders is new: no temporary file is left beside it.
        ->and(array_values(array_diff((array) scandir(dirname((string) $plan->file)), ['.', '..'])))->toBe(['PostPolicy.php']);
});

it('writes the methods a plan adds into the existing file, and the file keeps its mode', function (): void {
    [, $plan, $source] = finProtectorAddPlan();

    $file = (string) $plan->file;

    chmod($file, 0640);
    clearstatcache(true, $file);

    $applied = app(PolicyApplier::class)->apply($plan);

    clearstatcache(true, $file);

    expect($applied)->toBe($plan)
        ->and(file_get_contents($file))->toBe($plan->result)
        ->and(file_get_contents($file))->not->toBe($source)
        ->and(fileperms($file) & 0777)->toBe(0640);
});

it('writes what a forced plan replaces', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model, only: ['viewAny', 'view']);
    $keys = finProtectorKeysOf($tree, $resource);

    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', str_replace('$user->can(', 'true || $user->can(', finProtectorMethods($keys)), [$model, User::class]));

    $plan = app(PolicyPlanner::class)->plan([$model], [$model])[0];

    expect($plan->action)->toBe(PlanAction::Replace);

    $applied = app(PolicyApplier::class)->apply($plan);

    expect($applied)->toBe($plan)
        ->and(file_get_contents($file))->toBe($plan->result)
        ->and(file_get_contents($file))->not->toContain('true || ');
});

it('refuses a file that changed since the plan was made, and leaves it as it is', function (string $case): void {
    [$tree, $plan, $source] = finProtectorAddPlan();

    $file = (string) $plan->file;

    // Someone saves the file between the plan and the write, or takes it away.
    if ($case === 'the file was edited') {
        file_put_contents($file, $source."\n// edited since\n");
    } else {
        unlink($file);
    }

    $before = $tree->hash();
    $applied = app(PolicyApplier::class)->apply($plan);

    expect($applied)->not->toBe($plan)
        ->and($applied->action)->toBe(PlanAction::Skip)
        ->and($applied->refused)->toBe(['not written: app/Policies/PostPolicy.php changed since the plan was made'])
        ->and($applied->result)->toBeNull()
        ->and($applied->writes())->toBeFalse()
        // What was due can still be named on the line.
        ->and($applied->model)->toBe($plan->model)
        ->and($applied->policy)->toBe($plan->policy)
        ->and($applied->file)->toBe($plan->file)
        ->and($applied->add)->toBe($plan->add)
        ->and($applied->source)->toBe($plan->source)
        ->and($tree->hash())->toBe($before);

    if ($case === 'the file was edited') {
        expect(file_get_contents($file))->toBe($source."\n// edited since\n");
    } else {
        expect(file_exists($file))->toBeFalse();
    }
})->with([
    'the file was edited',
    'the file is gone',
]);

it('refuses a file it can no longer read as one that changed, and throws nothing', function (): void {
    [, $plan, $source] = finProtectorAddPlan();

    $file = (string) $plan->file;
    $mode = fileperms($file) & 0777;

    chmod($file, 0000);

    if (@file_get_contents($file) !== false) {
        chmod($file, $mode);

        $this->markTestSkipped('This user reads a file of mode 0000, so the case cannot be made.');
    }

    try {
        $applied = app(PolicyApplier::class)->apply($plan);
    } finally {
        chmod($file, $mode);
    }

    expect($applied->action)->toBe(PlanAction::Skip)
        ->and($applied->refused)->toBe(['not written: app/Policies/PostPolicy.php changed since the plan was made'])
        ->and(file_get_contents($file))->toBe($source);
});

it('refuses a file that appeared where a new one was planned, and leaves it as it is', function (): void {
    [$tree, $plan] = finProtectorCreatePlan();

    $appeared = "<?php\n\n// written by someone else, between the plan and the write\n";

    $tree->file('app/Policies/Blog/PostPolicy.php', $appeared);

    $before = $tree->hash();
    $applied = app(PolicyApplier::class)->apply($plan);

    expect($applied->action)->toBe(PlanAction::Skip)
        ->and($applied->refused)->toBe(['not written: app/Policies/Blog/PostPolicy.php appeared since the plan was made'])
        ->and($applied->result)->toBeNull()
        ->and($applied->add)->toBe($plan->add)
        ->and($applied->file)->toBe($plan->file)
        ->and(file_get_contents((string) $plan->file))->toBe($appeared)
        ->and($tree->hash())->toBe($before);
});

it('refuses to write the file of a class that PHP has loaded from another file', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $class = $tree->root.'Policies\\PostPolicy';

    $source = finProtectorPolicyCode($class, finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class]);
    $result = finProtectorPolicyCode($class, finProtectorMethods(['viewAny' => 'post.viewAny', 'view' => 'post.view']), [User::class]);

    $first = $tree->policy('Policies\\PostPolicy', $source);
    $second = $tree->file('copies/PostPolicy.php', $source);

    // The class comes from the copy. An edit of the first file would change a file PHP is not running.
    require_once $second;

    expect(class_exists($class, false))->toBeTrue()
        ->and((new ReflectionClass($class))->getFileName())->toBe($second);

    $plan = new PolicyPlan($model, PlanAction::Add, policy: $class, file: $first, add: ['view' => 'public function view(User $user): bool'], source: $source, result: $result);

    $before = $tree->hash();
    $applied = app(PolicyApplier::class)->apply($plan);

    expect($applied->action)->toBe(PlanAction::Skip)
        ->and($applied->refused)->toBe(["not written: the loaded class {$class} comes from another file"])
        ->and($applied->result)->toBeNull()
        ->and(file_get_contents($first))->toBe($source)
        ->and($tree->hash())->toBe($before)
        // Pointed at the file the class does come from, the same plan is written.
        ->and(app(PolicyApplier::class)->apply($plan->with(file: $second)))->toEqual($plan->with(file: $second))
        ->and(file_get_contents($second))->toBe($result);
});

it('passes on the writer\'s own reason, ahead of what the plan had refused already', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $result = finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class]);

    // A plan made by hand, with a target under the tree's vendor folder.
    $plan = new PolicyPlan($model, PlanAction::Create, policy: $tree->root.'Policies\\PostPolicy', file: $tree->path('vendor/acme/media/src/Policies/PostPolicy.php'), add: ['viewAny' => 'public function viewAny(User $user): bool'], refused: ['publish has no key'], result: $result);

    $before = $tree->hash();
    $applied = app(PolicyApplier::class)->apply($plan);

    expect($applied->action)->toBe(PlanAction::Skip)
        ->and($applied->refused)->toBe(['not written: the target is under a vendor folder', 'publish has no key'])
        ->and($applied->result)->toBeNull()
        ->and($applied->add)->toBe($plan->add)
        ->and($tree->hash())->toBe($before);
});

it('hands a plan that writes nothing back as it is, and touches no file', function (): void {
    [$tree, $plan, $source] = finProtectorAddPlan();

    $keep = $plan->with(action: PlanAction::Keep);
    $skip = $plan->with(action: PlanAction::Skip, refused: ['two models would write app/Policies/PostPolicy.php']);

    $before = $tree->hash();

    // Both still carry a result. It is the action that says whether a plan writes.
    expect($keep->result)->not->toBeNull()
        ->and(app(PolicyApplier::class)->apply($keep))->toBe($keep)
        ->and(app(PolicyApplier::class)->apply($skip))->toBe($skip)
        ->and($tree->hash())->toBe($before)
        ->and(file_get_contents((string) $plan->file))->toBe($source);
});

it('throws nothing where the folder of the file cannot be made, and says so', function (): void {
    [$tree, $plan] = finProtectorCreatePlan();

    // A file stands where the folder would go.
    $tree->file('app/Policies', 'not a folder');

    $before = $tree->hash();
    $applied = app(PolicyApplier::class)->apply($plan);

    expect($applied->action)->toBe(PlanAction::Skip)
        ->and($applied->refused)->toBe(['not written: the folder could not be created'])
        ->and($applied->result)->toBeNull()
        ->and($tree->hash())->toBe($before);
});

it('throws nothing for a plan that says it writes and names no file or holds no text', function (): void {
    [$tree, $plan] = finProtectorCreatePlan();

    $before = $tree->hash();

    expect(app(PolicyApplier::class)->apply($plan->with(file: null))->refused)->toBe(['not written: the plan names no file'])
        ->and(app(PolicyApplier::class)->apply($plan->with(result: null))->refused)->toBe(['not written: the plan holds no text'])
        ->and(app(PolicyApplier::class)->apply($plan->with(file: null))->action)->toBe(PlanAction::Skip)
        ->and($tree->hash())->toBe($before);
});

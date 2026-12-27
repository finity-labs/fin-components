<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\RegistrationState;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Generator\PolicyApplier;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Generator\ProviderText;
use FinityLabs\FinProtector\Generator\Registration;
use FinityLabs\FinProtector\Generator\RegistrationPlan;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Auth\Access\Gate as GateImplementation;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\Gate;

/**
 * The registration as a plan: which generated policies need a call in the
 * provider the generator writes, what that provider and the provider list
 * hold after the run, what stands in the way, and which models wait.
 *
 * Every test builds a host's project in a tree of its own and hands the
 * registration planner the policy plans the policy planner made for it, as
 * a run does. finProtectorRegistration() holds for every test that the tree
 * is the same before and after: the planner reads only.
 *
 * A policy class is never loaded here, and whether a file is there is asked
 * of the file: the tree's loader remembers a class it did not find.
 */

/**
 * The registration a run plans for a tree: from the policy plans given, or
 * from the ones the policy planner makes now. The tree's checksum is the
 * same before and after.
 *
 * @param  list<PolicyPlan>|null  $plans
 */
function finProtectorRegistration(HostTree $tree, ?array $plans = null): RegistrationPlan
{
    $plans ??= finProtectorPlans($tree);

    $before = $tree->hash();
    $registration = app(RegistrationPlanner::class)->plan($plans);

    expect($tree->hash())->toBe($before, 'the registration planner changed the tree');

    return $registration;
}

/**
 * A tree with one model of a package and its resource. Returns the tree,
 * the model, the class of the policy a run writes for it, and the resource.
 *
 * @return array{0: HostTree, 1: class-string, 2: string, 3: class-string}
 */
function finProtectorMediaTree(): array
{
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $resource = $tree->resource($media, only: ['viewAny', 'view']);

    return [$tree, $media, $tree->root.'Policies\\Vendor\\Media\\MediaPolicy', $resource];
}

/**
 * The state of each planned line, by model, in the plan's order.
 *
 * @return array<string, string>
 */
function finProtectorLineStates(RegistrationPlan $registration): array
{
    $states = [];

    foreach ($registration->registrations as $line) {
        $states[$line->model] = $line->state->value;
    }

    return $states;
}

/**
 * A provider of the generator's name as a host keeps it: the lines given as
 * the body of boot(), under the imports given, with $before standing in the
 * class ahead of boot().
 *
 * @param  list<string>  $imports
 */
function finProtectorProviderCode(HostTree $tree, string $boot, array $imports = ['Illuminate\\Support\\Facades\\Gate', 'Illuminate\\Support\\ServiceProvider'], string $before = ''): string
{
    return "<?php\n\nnamespace {$tree->root}Providers;\n\n"
        .implode('', array_map(static fn (string $import): string => "use {$import};\n", $imports))
        ."\nclass ProtectorPolicyServiceProvider extends ServiceProvider\n{\n{$before}    public function boot(): void\n    {\n{$boot}    }\n}\n";
}

/**
 * One call as it stands in boot(): on four lines, two levels in.
 */
function finProtectorCallLines(string $model, string $policy, string $gate = 'Gate'): string
{
    return "        {$gate}::policy(\n            \\{$model}::class,\n            \\{$policy}::class,\n        );\n";
}

/**
 * The tree's provider list with the generator's provider added as the
 * editor adds it to a list of short names under use lines.
 */
function finProtectorListWithEntry(HostTree $tree): string
{
    return "<?php\n\nuse {$tree->root}Providers\\AppServiceProvider;\nuse {$tree->root}Providers\\ProtectorPolicyServiceProvider;\n\nreturn [\n    AppServiceProvider::class,\n    ProtectorPolicyServiceProvider::class,\n];\n";
}

/**
 * A Gate of a class of the host's own that hands every call on to
 * Laravel's: it answers as Laravel's does, and is no instance of it.
 */
function finProtectorForeignGate(): void
{
    $gate = Gate::getFacadeRoot();

    Gate::swap(new class($gate)
    {
        public function __construct(private readonly object $gate) {}

        /**
         * @param  array<int, mixed>  $arguments
         */
        public function __call(string $method, array $arguments): mixed
        {
            return $this->gate->{$method}(...$arguments);
        }
    });
}

function finProtectorRunsAsRoot(): bool
{
    return function_exists('posix_geteuid') && posix_geteuid() === 0;
}

// ---- which policies get a line --------------------------------------------------------------------------------------

it('plans a line for a package\'s model whose policy this run creates', function (): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$media => PlanAction::Create])
        ->and($plans[0]->gave)->toBeNull()
        ->and(file_exists((string) $plans[0]->file))->toBeFalse();

    $registration = finProtectorRegistration($tree, $plans);

    expect($registration)->toBeInstanceOf(RegistrationPlan::class)
        ->and($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Due)])
        ->and($registration->registrations[0]->named)->toBeNull()
        ->and($registration->registrations[0]->reason)->toBeNull()
        ->and($registration->of($media))->toBe($registration->registrations[0])
        ->and($registration->of('\\'.strtolower($media)))->toBe($registration->registrations[0])
        ->and($registration->of($tree->root.'Models\\Nothing'))->toBeNull()
        ->and($registration->bringsIntoForce($media))->toBeTrue()
        ->and($registration->bringsIntoForce($tree->root.'Models\\Nothing'))->toBeFalse()
        ->and($registration->writes())->toBeTrue()
        ->and($registration->waiting)->toBe([])
        ->and($registration->unread)->toBe([])
        ->and($registration->asides)->toBe([])
        ->and($registration->asidesByModel)->toBe([])
        // The planner loaded no policy to find this out.
        ->and(class_exists($policy, false))->toBeFalse();
});

it('plans a line for a package\'s model whose policy an earlier run wrote and nothing registers', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorMediaTree();

    $tree->policy('Policies\\Vendor\\Media\\MediaPolicy', app(PolicyText::class)->newFile($policy, $media, BaseUser::class, finProtectorKeysOf($tree, $resource)));

    $plans = finProtectorPlans($tree);

    // The state Phase 10 left: written, complete, and not in force.
    expect(finProtectorActions($plans))->toBe([$media => PlanAction::Keep])
        ->and($plans[0]->gave)->toBeNull();

    $registration = finProtectorRegistration($tree, $plans);

    expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Due)])
        ->and($registration->bringsIntoForce($media))->toBeTrue()
        ->and($registration->providerResult)->toBe(app(ProviderText::class)->newFile($tree->providerClass(), $registration->registrations))
        ->and(class_exists($policy, false))->toBeFalse();
});

it('plans no line for an app model that Laravel\'s own rule reaches', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');

    $tree->resource($post, only: ['viewAny', 'view']);

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$post => PlanAction::Create])
        ->and($plans[0]->gave)->toBeNull();

    $registration = finProtectorRegistration($tree, $plans);

    // Nothing to register: no line, no provider, no entry, and the list is not even read.
    expect($registration->registrations)->toBe([])
        ->and($registration->of($post))->toBeNull()
        ->and($registration->bringsIntoForce($post))->toBeFalse()
        ->and($registration->writes())->toBeFalse()
        ->and($registration->providerClass)->toBe($tree->providerClass())
        ->and($registration->providerFile)->toBe($tree->path('app/Providers/ProtectorPolicyServiceProvider.php'))
        ->and($registration->providerExists)->toBeFalse()
        ->and($registration->providerSource)->toBeNull()
        ->and($registration->providerResult)->toBeNull()
        ->and($registration->entry)->toBeNull()
        ->and($registration->entryReason)->toBeNull()
        ->and($registration->listSource)->toBeNull()
        ->and($registration->listResult)->toBeNull()
        ->and($registration->unread)->toBe([])
        ->and($registration->asides)->toBe([]);

    // Written and still not given, because this process looked for the class before its file was there: Laravel's rule reaches the place, so no line either.
    $tree->file(substr((string) $plans[0]->file, strlen($tree->path()) + 1), (string) $plans[0]->result);
    app(PermissionRegistry::class)->forget();

    $later = finProtectorPlans($tree);

    expect(finProtectorActions($later))->toBe([$post => PlanAction::Keep])
        ->and($later[0]->gave)->toBeNull()
        ->and(finProtectorRegistration($tree, $later)->registrations)->toBe([]);
});

it('plans no line for a model Laravel gives a policy for, whatever class that is', function (string $case): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($media, only: ['viewAny', 'view']);

    if ($case === 'a policy registered by hand') {
        // It lacks a method the resource declares, so the run adds to it: a plan that writes, and no line.
        $rules = $tree->root.'Rules\\MediaRules';
        $tree->policy('Rules\\MediaRules', finProtectorPolicyCode($rules, finProtectorMethods(['viewAny' => 'media.viewAny']), [User::class]));

        Gate::policy($media, $rules);
    } else {
        // The host's own guess gives the app model's policy for the package's model of the same short name.
        $own = $tree->model('Models\\Media');
        $tree->resource($own, only: ['viewAny', 'view']);
        $rules = $tree->root.'Policies\\MediaPolicy';
        $tree->policy('Policies\\MediaPolicy', finProtectorPolicyCode($rules, finProtectorMethods(['viewAny' => 'media.viewAny', 'view' => 'media.view']), [User::class]));

        Gate::guessPolicyNamesUsing(static fn (string $class): string => $tree->root.'Policies\\'.class_basename($class).'Policy');
    }

    $plans = finProtectorPlans($tree);

    foreach ($plans as $plan) {
        expect($plan->gave)->toBe($rules);
    }

    $registration = finProtectorRegistration($tree, $plans);

    // Never a line over a class that is in force, a package's model included.
    expect($registration->registrations)->toBe([])
        ->and($registration->writes())->toBeFalse()
        ->and($registration->waiting)->toBe([])
        ->and($registration->unread)->toBe([]);
})->with([
    'a policy registered by hand',
    'another model\'s policy that the host\'s guess gives',
]);

it('plans no line for a skipped plan whose policy has no file on disk', function (string $case): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    if ($case === 'a model whose policy cannot be made') {
        $closed = $tree->root.'Rules\\ClosedRules';
        $tree->policy('Rules\\ClosedRules', finProtectorPolicyCode($closed, "    public function __construct()\n    {\n        throw new \\RuntimeException('the ledger is closed');\n    }\n"));

        Gate::policy($media, $closed);

        $plans = finProtectorPlans($tree);

        expect($plans[0]->refused)->toBe(['its policy could not be made: the ledger is closed'])
            ->and($plans[0]->policy)->toBeNull();
    } else {
        $made = finProtectorPlans($tree);

        expect(finProtectorActions($made))->toBe([$media => PlanAction::Create]);

        if ($case === 'a skipped plan that carries a file that is not there') {
            // The plan a refused add ends as, for a file that is gone since: nothing of it marks a new file, so the file itself is asked.
            $plans = [$made[0]->with(action: PlanAction::Skip, add: [], result: null, refused: ['nothing is added'])];
        } else {
            if ($case === 'a new file that could not be written') {
                // A file stands where the folder would go.
                $tree->file('app/Policies', 'not a folder');
            } else {
                // Another file took the place between the plan and the write. What it holds is not the run's to say.
                $tree->file(substr((string) $made[0]->file, strlen($tree->path()) + 1), "<?php\n\n// someone else's\n");
            }

            $plans = [app(PolicyApplier::class)->apply($made[0])];

            expect($plans[0]->refused[0])->toStartWith('not written: ')
                ->and($plans[0]->add)->not->toBe([])
                ->and($plans[0]->source)->toBeNull();
        }

        // The skipped plan keeps the class and the file.
        expect($plans[0]->policy)->toBe($policy)
            ->and($plans[0]->file)->toBe($made[0]->file)
            ->and(is_file((string) $plans[0]->file))->toBe($case === 'a new file that could not be written because another file took its place');
    }

    expect($plans[0]->action)->toBe(PlanAction::Skip)
        ->and($plans[0]->gave)->toBeNull();

    $registration = finProtectorRegistration($tree, $plans);

    expect($registration->registrations)->toBe([])
        ->and($registration->writes())->toBeFalse()
        ->and($registration->waiting)->toBe([]);
})->with([
    'a model whose policy cannot be made',
    'a new file that could not be written',
    'a new file that could not be written because another file took its place',
    'a skipped plan that carries a file that is not there',
]);

it('plans a line for a skipped plan whose policy\'s file is on disk', function (string $case): void {
    if ($case === 'an add that could not be written: the file is read-only' && finProtectorRunsAsRoot()) {
        test()->markTestSkipped('root can write a read-only file, so the add is written.');
    }

    [$tree, $media, $policy, $resource] = finProtectorMediaTree();
    $keys = finProtectorKeysOf($tree, $resource);

    // Written by an earlier run, not in force, and one method short.
    $file = $tree->policy('Policies\\Vendor\\Media\\MediaPolicy', app(PolicyText::class)->newFile($policy, $media, BaseUser::class, ['viewAny' => $keys['viewAny']]));

    $made = finProtectorPlans($tree);

    expect(finProtectorActions($made))->toBe([$media => PlanAction::Add])
        ->and(array_keys($made[0]->add))->toBe(['view']);

    if ($case === 'an add that could not be written: the file is read-only') {
        chmod($file, 0440);

        $plan = app(PolicyApplier::class)->apply($made[0]);

        expect($plan->refused)->toBe(['not written: the file is not writable']);
    } elseif ($case === 'an add that could not be written: the file changed since the plan was made') {
        file_put_contents($file, file_get_contents($file)."\n// saved by hand\n");

        $plan = app(PolicyApplier::class)->apply($made[0]);

        expect($plan->refused)->toBe(['not written: app/Policies/Vendor/Media/MediaPolicy.php changed since the plan was made']);
    } else {
        // The plan a refused add ends as: skipped, with the policy's class and its file, and nothing to write.
        $plan = $made[0]->with(action: PlanAction::Skip, add: [], source: null, result: null, refused: ['nothing is added']);
    }

    expect($plan->action)->toBe(PlanAction::Skip)
        ->and($plan->policy)->toBe($policy)
        ->and($plan->file)->toBe($file)
        ->and($plan->gave)->toBeNull();

    $registration = finProtectorRegistration($tree, [$plan]);

    // The policy is registered as it is: the refusal stands, and the next run finds the class in force and adds.
    expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Due)])
        ->and($registration->bringsIntoForce($media))->toBeTrue()
        ->and($registration->providerResult)->toBe(app(ProviderText::class)->newFile($tree->providerClass(), $registration->registrations));
})->with([
    'an add that could not be written: the file is read-only',
    'an add that could not be written: the file changed since the plan was made',
    'an add that was refused',
]);

// ---- the host's own policy guess ------------------------------------------------------------------------------------

it('reads the host\'s policy guess from the Gate on this version of Laravel', function (): void {
    $property = new ReflectionProperty(GateImplementation::class, RegistrationPlanner::GUESS);
    $gate = Gate::getFacadeRoot();

    expect(RegistrationPlanner::GUESS)->toBe('guessPolicyNamesUsingCallback')
        ->and($gate)->toBeInstanceOf(GateImplementation::class)
        // No host callback: Laravel's own naming rule decides.
        ->and($property->getValue($gate))->toBeNull();

    $callback = static fn (string $class): string => $class.'Rules';

    Gate::guessPolicyNamesUsing($callback);

    expect($property->getValue($gate))->toBe($callback)
        // It can be asked about a class that is not there yet.
        ->and($property->getValue($gate)('App\\Domain\\Billing\\Invoice'))->toBe('App\\Domain\\Billing\\InvoiceRules');
});

it('plans a line for an app model where the host\'s guess does not give the generated class, and none where it does', function (string $case, bool $line): void {
    [$tree, $media, $mediaPolicy] = finProtectorMediaTree();
    $post = $tree->model('Models\\Post');
    $postPolicy = $tree->root.'Policies\\PostPolicy';

    $tree->resource($post, only: ['viewAny', 'view']);

    Gate::guessPolicyNamesUsing(match ($case) {
        'a guess that gives a class named otherwise' => static fn (string $class): string => $class.'Rules',
        'a guess that gives several names, none of them the generated class' => static fn (string $class): array => [$class.'Rules', str_replace('\\Models\\', '\\Rules\\', $class)],
        'a guess that gives the generated class' => static fn (string $class): string => str_replace('\\Models\\', '\\Policies\\', $class).'Policy',
        'a guess that gives the generated class among several names, in another case' => static fn (string $class): array => [$class.'Rules', '\\'.strtoupper(str_replace('\\Models\\', '\\Policies\\', $class).'Policy')],
    });

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$media => PlanAction::Create, $post => PlanAction::Create])
        ->and($plans[1]->policy)->toBe($postPolicy)
        ->and($plans[1]->gave)->toBeNull();

    $registration = finProtectorRegistration($tree, $plans);

    // The package's model gets its line whatever the guess says: no guess of the app reaches Policies\Vendor.
    expect(finProtectorLineStates($registration))->toBe($line ? [$media => 'due', $post => 'due'] : [$media => 'due'])
        ->and($registration->of($post)?->policy)->toBe($line ? $postPolicy : null)
        ->and($registration->bringsIntoForce($post))->toBe($line)
        // The guess was read and answered: nothing is left open.
        ->and($registration->unread)->toBe([])
        ->and($registration->asides)->toBe([])
        ->and($registration->asidesByModel)->toBe([]);
})->with([
    'a guess that gives a class named otherwise' => ['a guess that gives a class named otherwise', true],
    'a guess that gives several names, none of them the generated class' => ['a guess that gives several names, none of them the generated class', true],
    'a guess that gives the generated class' => ['a guess that gives the generated class', false],
    'a guess that gives the generated class among several names, in another case' => ['a guess that gives the generated class among several names, in another case', false],
]);

it('plans a line for a package\'s model, none for an app model\'s policy at its target, and says under -v that the guess was not read, where the Gate is of a class the property cannot be read from', function (): void {
    [$tree, $media] = finProtectorMediaTree();
    $post = $tree->model('Models\\Post');

    $tree->resource($post, only: ['viewAny', 'view']);

    // The host has a guess of its own, and a Gate of its own class around Laravel's.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');
    finProtectorForeignGate();

    expect(Gate::getFacadeRoot())->not->toBeInstanceOf(GateImplementation::class);

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$media => PlanAction::Create, $post => PlanAction::Create]);

    $registration = finProtectorRegistration($tree, $plans);

    // Whether the guess finds the policy at its target cannot be known: no line for it, and the plan says which model that leaves open.
    expect(finProtectorLineStates($registration))->toBe([$media => 'due'])
        ->and($registration->of($post))->toBeNull()
        ->and($registration->unread)->toBe([$post])
        ->and($registration->asides)->toBe(['the host\'s policy guess could not be read'])
        // The note is held under the app model it is about, for that model's own line. A package's model never needs the guess.
        ->and($registration->asidesByModel)->toBe([$post => ['the host\'s policy guess could not be read']]);
});

it('plans a line for a package\'s model, none for an app model\'s policy at its target, and says under -v that the guess was not read, where the callback throws for the model', function (): void {
    [$tree, $media] = finProtectorMediaTree();
    $post = $tree->model('Models\\Post');

    $tree->resource($post, only: ['viewAny', 'view']);

    // A callback that always throws stops the registry's own reading of the model. This one answers while the policy plans are made, and throws from then on.
    $closed = false;

    Gate::guessPolicyNamesUsing(static function (string $class) use (&$closed): string {
        if ($closed) {
            throw new RuntimeException('the guess is closed');
        }

        return $class.'Rules';
    });

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$media => PlanAction::Create, $post => PlanAction::Create]);

    $closed = true;

    $registration = finProtectorRegistration($tree, $plans);

    expect(finProtectorLineStates($registration))->toBe([$media => 'due'])
        ->and($registration->of($post))->toBeNull()
        ->and($registration->unread)->toBe([$post])
        ->and($registration->asides)->toBe(["the host's policy guess could not be asked about {$post}: the guess is closed"])
        ->and($registration->asidesByModel)->toBe([$post => ["the host's policy guess could not be asked about {$post}: the guess is closed"]]);
});

it('holds each note under the model it is about, on one line: the unread guess under every app model that needed it, a guess that throws under the model it threw for', function (): void {
    [$tree, $media] = finProtectorMediaTree();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post, only: ['viewAny', 'view']);
    $tree->resource($order, only: ['viewAny', 'view']);

    // The guess answers while the policy plans are made. From then on it throws for the one model, with a message of two lines.
    $closedFor = null;

    Gate::guessPolicyNamesUsing(static function (string $class) use (&$closedFor): string {
        if ($class === $closedFor) {
            throw new RuntimeException("the guess is closed\n  for this model");
        }

        return $class.'Rules';
    });

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$media => PlanAction::Create, $post => PlanAction::Create, $order => PlanAction::Create]);

    // A guess that answers for every model leaves nothing to note.
    expect(finProtectorRegistration($tree, $plans)->asidesByModel)->toBe([]);

    // It throws for the first of the two app models: the one after it is asked and answered.
    $closedFor = $post;

    $registration = finProtectorRegistration($tree, $plans);
    $said = "the host's policy guess could not be asked about {$post}: the guess is closed for this model";

    // The note is about the one model it threw for, and stands on one line there. The plan's own list keeps the message as it was thrown.
    expect($registration->asidesByModel)->toBe([$post => [$said]])
        ->and($registration->asides)->toBe(["the host's policy guess could not be asked about {$post}: the guess is closed\n  for this model"])
        ->and($registration->asidesOf($post))->toBe([$said])
        // A model is found as a line's model is: without regard to case and to a leading backslash.
        ->and($registration->asidesOf('\\'.strtoupper($post)))->toBe([$said])
        ->and($registration->asidesOf($order))->toBe([])
        ->and($registration->asidesOf($media))->toBe([]);

    // A guess that cannot be read is said once in the plan's list, and under every app model that needed it.
    finProtectorForeignGate();

    $registration = finProtectorRegistration($tree, $plans);

    expect($registration->asides)->toBe(['the host\'s policy guess could not be read'])
        ->and($registration->asidesByModel)->toBe([
            $post => ['the host\'s policy guess could not be read'],
            $order => ['the host\'s policy guess could not be read'],
        ])
        ->and($registration->asidesOf($media))->toBe([]);
});

it('plans a line for an app model\'s policy that is not at its target, with no host guess and with one that could not be read', function (bool $foreignGate): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post, only: ['viewAny']);

    // A policy file elsewhere in the app that nothing registers and no naming rule reaches.
    $rules = $tree->root.'Policies\\Legacy\\PostRules';
    $file = $tree->policy('Policies\\Legacy\\PostRules', finProtectorPolicyCode($rules, finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class]));

    if ($foreignGate) {
        finProtectorForeignGate();
    }

    $made = finProtectorPlans($tree);

    expect(finProtectorActions($made))->toBe([$post => PlanAction::Create])
        ->and($made[0]->gave)->toBeNull();

    // The policy at the target: Laravel's own rule reaches it, and a guess that was not read may.
    expect(finProtectorRegistration($tree, $made)->registrations)->toBe([])
        ->and(finProtectorRegistration($tree, $made)->unread)->toBe($foreignGate ? [$post] : []);

    // The plan of a model whose policy is that other file, kept as it is: nothing finds the class there, so it gets its line.
    $elsewhere = $made[0]->with(action: PlanAction::Keep, policy: $rules, file: $file, add: [], result: null);

    $registration = finProtectorRegistration($tree, [$elsewhere]);

    expect($registration->registrations)->toEqual([new Registration($post, $rules, RegistrationState::Due)])
        ->and($registration->unread)->toBe([])
        ->and($registration->asides)->toBe($foreignGate ? ['the host\'s policy guess could not be read'] : [])
        // The model gets its call and is not left open, and its line still says that the guess was not read.
        ->and($registration->asidesByModel)->toBe($foreignGate ? [$post => ['the host\'s policy guess could not be read']] : []);
})->with([
    'no host guess' => [false],
    'a guess that could not be read' => [true],
]);

// ---- the provider's content -----------------------------------------------------------------------------------------

it('plans a new provider with every due line where the app has none', function (): void {
    [$tree, $media, $mediaPolicy] = finProtectorMediaTree();
    $video = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Video');
    $post = $tree->model('Models\\Post');

    $tree->resource($video, only: ['viewAny']);
    $tree->resource($post, only: ['viewAny']);

    $list = (string) file_get_contents($tree->path('bootstrap/providers.php'));

    $registration = finProtectorRegistration($tree);

    $lines = [
        new Registration($media, $mediaPolicy, RegistrationState::Due),
        new Registration($video, $tree->root.'Policies\\Vendor\\Media\\VideoPolicy', RegistrationState::Due),
    ];

    expect($registration->registrations)->toEqual($lines)
        ->and($registration->providerClass)->toBe($tree->providerClass())
        ->and($registration->providerFile)->toBe($tree->path('app/Providers/ProtectorPolicyServiceProvider.php'))
        ->and($registration->providerExists)->toBeFalse()
        ->and($registration->providerSource)->toBeNull()
        ->and($registration->providerResult)->toBe(app(ProviderText::class)->newFile($tree->providerClass(), $lines))
        ->and($registration->providerResult)->toContain(finProtectorCallLines($media, $mediaPolicy).finProtectorCallLines($video, $tree->root.'Policies\\Vendor\\Media\\VideoPolicy')."    }\n}\n")
        ->and(finProtectorLint((string) $registration->providerResult))->toBe('ok')
        // The entry is due, and the list's result is the list plus the entry, written as the file writes its own.
        ->and($registration->entry)->toBe(RegistrationState::Due)
        ->and($registration->entryReason)->toBeNull()
        ->and($registration->noList())->toBeFalse()
        ->and($registration->listFile)->toBe($tree->path('bootstrap/providers.php'))
        ->and($registration->listSource)->toBe($list)
        ->and($registration->listResult)->toBe(finProtectorListWithEntry($tree))
        ->and(finProtectorLint((string) $registration->listResult))->toBe('ok')
        ->and($registration->writes())->toBeTrue()
        ->and($registration->bringsIntoForce($media))->toBeTrue()
        ->and($registration->bringsIntoForce($video))->toBeTrue()
        ->and($registration->bringsIntoForce($post))->toBeFalse();
});

it('plans the lines at the end of boot() where a class of that name is in the app already, under the file\'s own name for the facade', function (): void {
    [$tree, $media, $mediaPolicy] = finProtectorMediaTree();
    $video = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Video');
    $videoPolicy = $tree->root.'Policies\\Vendor\\Media\\VideoPolicy';

    $tree->resource($video, only: ['viewAny']);

    // The host wrote the class itself: the facade under an alias, a line of its own in boot(), a method after it.
    $kept = "        G::policy(\\Acme\\Audit\\Entry::class, \\App\\Policies\\EntryPolicy::class);\n";
    $source = str_replace(
        "        G::policy(\\Acme\\Audit\\Entry::class, \\App\\Policies\\EntryPolicy::class);\n    }\n}\n",
        "        G::policy(\\Acme\\Audit\\Entry::class, \\App\\Policies\\EntryPolicy::class);\n    }\n\n    public function provides(): array\n    {\n        return [];\n    }\n}\n",
        finProtectorProviderCode($tree, $kept, ['Illuminate\\Support\\Facades\\Gate as G', 'Illuminate\\Support\\ServiceProvider']),
    );

    $tree->provider($source);

    $registration = finProtectorRegistration($tree);

    $added = finProtectorCallLines($media, $mediaPolicy, 'G').finProtectorCallLines($video, $videoPolicy, 'G');

    expect(finProtectorLineStates($registration))->toBe([$media => 'due', $video => 'due'])
        ->and($registration->providerExists)->toBeTrue()
        ->and($registration->providerSource)->toBe($source)
        // Both calls after the host's own line, in the plans' order, and not one other byte changed.
        ->and($registration->providerResult)->toBe(str_replace($kept, $kept.$added, $source))
        ->and(substr_count((string) $registration->providerResult, "\nuse "))->toBe(2)
        ->and(finProtectorLint((string) $registration->providerResult))->toBe('ok')
        // A provider file that is there and not listed gets its entry too.
        ->and($registration->entry)->toBe(RegistrationState::Due)
        ->and($registration->listResult)->toBe(finProtectorListWithEntry($tree));
});

it('adds the facade\'s use line where the file has none', function (string $case): void {
    [$tree, $media, $mediaPolicy] = finProtectorMediaTree();

    $statement = "        \$this->loadViewsFrom(__DIR__, 'shop');\n";

    $source = match ($case) {
        'a boot() with a statement' => finProtectorProviderCode($tree, $statement, ['Illuminate\\Support\\ServiceProvider']),
        'no boot() at all' => "<?php\n\nnamespace {$tree->root}Providers;\n\nuse Illuminate\\Support\\ServiceProvider;\n\nclass ProtectorPolicyServiceProvider extends ServiceProvider\n{\n    public function register(): void\n    {\n    }\n}\n",
        'the short name stands for another class in the file' => finProtectorProviderCode($tree, $statement, ['Illuminate\\Contracts\\Auth\\Access\\Gate', 'Illuminate\\Support\\ServiceProvider']),
    };

    $tree->provider($source);

    $registration = finProtectorRegistration($tree);
    $result = (string) $registration->providerResult;

    expect(finProtectorLineStates($registration))->toBe([$media => 'due'])
        ->and($registration->providerSource)->toBe($source)
        ->and(finProtectorLint($result))->toBe('ok');

    if ($case === 'the short name stands for another class in the file') {
        // No second import of that name: the call names the facade in full.
        expect($result)->toBe(str_replace($statement, $statement.finProtectorCallLines($media, $mediaPolicy, '\\Illuminate\\Support\\Facades\\Gate'), $source));

        return;
    }

    $use = "use Illuminate\\Support\\ServiceProvider;\nuse Illuminate\\Support\\Facades\\Gate;\n";

    expect($result)->toContain($use)
        ->and(substr_count($result, 'use Illuminate\\Support\\Facades\\Gate;'))->toBe(1)
        ->and($result)->toContain(finProtectorCallLines($media, $mediaPolicy));

    // With the use line and the call taken out again, the file is as the host wrote it.
    if ($case === 'a boot() with a statement') {
        expect(str_replace([$use, finProtectorCallLines($media, $mediaPolicy)], ["use Illuminate\\Support\\ServiceProvider;\n", ''], $result))->toBe($source);
    } else {
        expect($result)->toContain("    public function boot(): void\n    {\n".finProtectorCallLines($media, $mediaPolicy)."    }\n")
            ->and($result)->toContain("    public function register(): void\n    {\n    }\n");
    }
})->with([
    'a boot() with a statement',
    'no boot() at all',
    'the short name stands for another class in the file',
]);

// ---- the lines that are there ---------------------------------------------------------------------------------------

it('does not plan a line that is there, in any spelling', function (string $case): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    $short = 'MediaPolicy';
    $policyImport = $policy.' as Rules';

    $source = match ($case) {
        // The prototype's F2: the same model and policy.
        'F2: the call as a run writes it' => app(ProviderText::class)->newFile($tree->providerClass(), [new Registration($media, $policy, RegistrationState::Due)]),
        'the call on one line' => finProtectorProviderCode($tree, "        Gate::policy(\\{$media}::class, \\{$policy}::class);\n"),
        // The prototype's F4: the model by an import, under an alias of the facade.
        'F4: the model by an import, under an alias of the facade' => finProtectorProviderCode($tree, "        G::policy(Media::class, Rules::class);\n", [$media, $policyImport, 'Illuminate\\Support\\Facades\\Gate as G', 'Illuminate\\Support\\ServiceProvider']),
        'two strings' => finProtectorProviderCode($tree, '        Gate::policy('.var_export($media, true).', '.var_export('\\'.$policy, true).");\n"),
        'Laravel\'s global alias' => finProtectorProviderCode($tree, "        \\Gate::policy(\\{$media}::class, \\{$policy}::class);\n", ['Illuminate\\Support\\ServiceProvider']),
        'the facade in full' => finProtectorProviderCode($tree, "        \\Illuminate\\Support\\Facades\\Gate::policy(\\{$media}::class, \\{$policy}::class);\n", ['Illuminate\\Support\\ServiceProvider']),
        'in another method than boot()' => finProtectorProviderCode($tree, '', before: "    public function register(): void\n    {\n        Gate::policy(\\{$media}::class, \\{$policy}::class);\n    }\n\n"),
        'the policy in another case' => finProtectorProviderCode($tree, "        Gate::policy(\\{$media}::class, \\".strtoupper($policy)."::class);\n"),
        'beside a call for another model and one for another policy of another model' => finProtectorProviderCode($tree, "        Gate::policy(\\Acme\\Audit\\Entry::class, \\{$policy}::class);\n        Gate::policy(\\{$media}::class, \\{$policy}::class);\n"),
    };

    $tree->provider($source);
    $tree->providers("<?php\n\nreturn [\n    {$tree->root}Providers\\AppServiceProvider::class,\n    \\{$tree->root}Providers\\ProtectorPolicyServiceProvider::class,\n];\n");

    $registration = finProtectorRegistration($tree);

    expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::There)])
        ->and($registration->providerExists)->toBeTrue()
        ->and($registration->providerSource)->toBe($source)
        ->and($registration->providerResult)->toBeNull()
        // The provider is listed, in a spelling of the host's own: the entry is there too, and the run writes nothing.
        ->and($registration->entry)->toBe(RegistrationState::There)
        ->and($registration->listResult)->toBeNull()
        ->and($registration->writes())->toBeFalse()
        // Both are there and Laravel still gives none: this run brings nothing into force.
        ->and($registration->bringsIntoForce($media))->toBeFalse();
})->with([
    'F2: the call as a run writes it',
    'the call on one line',
    'F4: the model by an import, under an alias of the facade',
    'two strings',
    'Laravel\'s global alias',
    'the facade in full',
    'in another method than boot()',
    'the policy in another case',
    'beside a call for another model and one for another policy of another model',
]);

it('plans its own call beside a call that writes the model in another case, since the Gate matches the name as an exact string', function (string $case): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    $written = strtolower($media);

    expect($written)->not->toBe($media);

    // PHP takes the name for the same class. The Gate keeps it as it is written and finds nothing under the model's own name, so the call registers nothing for the model.
    $kept = $case === 'with the same policy'
        ? "        Gate::policy(\\{$written}::class, \\{$policy}::class);\n"
        : "        Gate::policy(\\{$written}::class, \\{$tree->root}Policies\\MediaPolicy::class);\n";

    $source = finProtectorProviderCode($tree, $kept);

    $tree->provider($source);

    $registration = finProtectorRegistration($tree);

    // Neither there nor another: the run's own call is due, and the host's line stays as it is.
    expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Due)])
        ->and($registration->providerResult)->toBe(str_replace($kept, $kept.finProtectorCallLines($media, $policy), $source))
        ->and($registration->entry)->toBe(RegistrationState::Due)
        ->and($registration->bringsIntoForce($media))->toBeTrue();

    // The reason, on this version of Laravel: registered under the other spelling, the Gate gives nothing for the model.
    Gate::policy($written, $policy);

    expect(Gate::policies())->toHaveKey($written)
        ->and(Gate::policies())->not->toHaveKey($media)
        ->and(Gate::getPolicyFor($media))->toBeNull();
})->with([
    'with the same policy',
    'with another policy',
]);

it('leaves a line for the same model with another policy alone and holds it as Another with the class the provider names', function (): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    // The prototype's F3: the same model with another policy.
    $other = $tree->root.'Policies\\MediaPolicy';
    $source = finProtectorProviderCode($tree, "        Gate::policy(\\{$media}::class, \\{$other}::class);\n");

    $tree->provider($source);

    $registration = finProtectorRegistration($tree);

    expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Another, named: $other)])
        ->and($registration->of($media)?->named)->toBe($other)
        ->and($registration->of($media)?->reason)->toBeNull()
        // No content is planned for it, and no entry on its account: the provider holds only that call and stays unlisted.
        ->and($registration->providerSource)->toBe($source)
        ->and($registration->providerResult)->toBeNull()
        ->and($registration->entry)->toBeNull()
        ->and($registration->listSource)->toBeNull()
        ->and($registration->listResult)->toBeNull()
        ->and($registration->writes())->toBeFalse()
        ->and($registration->bringsIntoForce($media))->toBeFalse()
        ->and($registration->waiting)->toBe([]);
});

it('plans the other lines of a provider as if a call for another policy were not there', function (): void {
    [$tree, $media, $policy] = finProtectorMediaTree();
    $video = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Video');
    $videoPolicy = $tree->root.'Policies\\Vendor\\Media\\VideoPolicy';

    $tree->resource($video, only: ['viewAny']);

    $other = $tree->root.'Policies\\MediaPolicy';
    $kept = "        Gate::policy(\\{$media}::class, \\{$other}::class);\n";
    $source = finProtectorProviderCode($tree, $kept);

    $tree->provider($source);

    $registration = finProtectorRegistration($tree);

    expect($registration->registrations)->toEqual([
        new Registration($media, $policy, RegistrationState::Another, named: $other),
        new Registration($video, $videoPolicy, RegistrationState::Due),
    ])
        // The host's call stays as it is, and the other model's call follows it.
        ->and($registration->providerResult)->toBe(str_replace($kept, $kept.finProtectorCallLines($video, $videoPolicy), $source))
        ->and($registration->entry)->toBe(RegistrationState::Due)
        ->and($registration->bringsIntoForce($video))->toBeTrue()
        ->and($registration->bringsIntoForce($media))->toBeFalse();
});

it('passes over a call it cannot follow', function (): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    $other = $tree->root.'Policies\\MediaPolicy';

    // A loop over variables, a call on another object, a call in a comment, a call of another class, and a call with one argument: none says what is registered for the model.
    $body = "        foreach (\$this->more as \$model => \$rules) {\n            Gate::policy(\$model, \$rules);\n        }\n\n"
        ."        app(\\Illuminate\\Contracts\\Auth\\Access\\Gate::class)->policy(\\{$media}::class, \\{$other}::class);\n"
        ."        // Gate::policy(\\{$media}::class, \\{$other}::class);\n"
        ."        Registry::policy(\\{$media}::class, \\{$other}::class);\n"
        ."        Gate::policy(\\{$media}::class);\n";

    $source = finProtectorProviderCode($tree, $body, before: "    /** @var array<string, string> */\n    protected array \$more = [];\n\n");

    $tree->provider($source);

    $registration = finProtectorRegistration($tree);

    expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Due)])
        ->and($registration->providerResult)->toBe(str_replace("        Gate::policy(\\{$media}::class);\n", "        Gate::policy(\\{$media}::class);\n".finProtectorCallLines($media, $policy), $source))
        ->and($registration->asides)->toBe([]);
});

// ---- the entry ------------------------------------------------------------------------------------------------------

it('plans the entry only where it is missing, and for a provider file that is there and not listed', function (string $case): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    $listed = "<?php\n\nreturn [\n    {$tree->root}Providers\\AppServiceProvider::class,\n    \\".strtoupper($tree->providerClass())."::class,\n];\n";

    if ($case !== 'the call is due and the provider is listed already') {
        $tree->provider(app(ProviderText::class)->newFile($tree->providerClass(), [new Registration($media, $policy, RegistrationState::Due)]));
    }

    if ($case !== 'the call is there and the provider is not listed') {
        $tree->providers($listed);
    }

    $registration = finProtectorRegistration($tree);

    expect(finProtectorLineStates($registration))->toBe([$media => $case === 'the call is due and the provider is listed already' ? 'due' : 'there']);

    if ($case === 'the call is there and the provider is not listed') {
        // The half-made state a failed list edit leaves: the run that needs the line in force adds the entry.
        expect($registration->providerResult)->toBeNull()
            ->and($registration->entry)->toBe(RegistrationState::Due)
            ->and($registration->listResult)->toBe(finProtectorListWithEntry($tree))
            ->and($registration->writes())->toBeTrue()
            ->and($registration->bringsIntoForce($media))->toBeTrue();

        return;
    }

    // Listed, in any spelling: not added twice.
    expect($registration->entry)->toBe(RegistrationState::There)
        ->and($registration->entryReason)->toBeNull()
        ->and($registration->listSource)->toBe($listed)
        ->and($registration->listResult)->toBeNull()
        ->and($registration->providerResult === null)->toBe($case === 'the call is there and the provider is listed')
        ->and($registration->writes())->toBe($case === 'the call is due and the provider is listed already')
        ->and($registration->bringsIntoForce($media))->toBe($case === 'the call is due and the provider is listed already');
})->with([
    'the call is there and the provider is not listed',
    'the call is there and the provider is listed',
    'the call is due and the provider is listed already',
]);

it('takes the entry as there where the application has the provider loaded', function (string $case): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    if ($case === 'no bootstrap/providers.php') {
        $tree->withoutProviders();
    } else {
        $tree->providers("<?php\n\nreturn array_merge([\n    {$tree->root}Providers\\AppServiceProvider::class,\n], [{$tree->root}Providers\\ProtectorPolicyServiceProvider::class]);\n");
    }

    // Without the application's word the entry cannot be written, and the run says so.
    $unloaded = finProtectorRegistration($tree);

    expect($unloaded->entry)->toBe(RegistrationState::Blocked)
        ->and($unloaded->bringsIntoForce($media))->toBeFalse();

    $tree->loadedProvider();

    $registration = finProtectorRegistration($tree);

    // The application registers the provider already, by whatever means: the list is not asked, and nothing is said about it.
    expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Due)])
        ->and($registration->entry)->toBe(RegistrationState::There)
        ->and($registration->entryReason)->toBeNull()
        ->and($registration->noList())->toBeFalse()
        ->and($registration->listSource)->toBeNull()
        ->and($registration->listResult)->toBeNull()
        ->and($registration->providerResult)->not->toBeNull()
        ->and($registration->bringsIntoForce($media))->toBeTrue();
})->with([
    'no bootstrap/providers.php',
    'a list the editor cannot read',
]);

// ---- what stands in the way -----------------------------------------------------------------------------------------

it('says what stands in the way and plans no write for it', function (string $case): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    match ($case) {
        'no bootstrap/providers.php' => $tree->withoutProviders(),
        'a list the editor cannot read' => $tree->providers("<?php\n\nreturn array_merge([\n    {$tree->root}Providers\\AppServiceProvider::class,\n], []);\n"),
        'a list that does not parse' => $tree->providers("<?php\n\nreturn [\n    {$tree->root}Providers\\AppServiceProvider::class\n    {$tree->root}Providers\\Other::class,\n];\n"),
        'a boot() that returns before its end' => $tree->provider(finProtectorProviderCode($tree, "        if (! \$this->app->isLocal()) {\n            return;\n        }\n\n        \$this->loadViewsFrom(__DIR__, 'shop');\n")),
        'a provider file that does not parse' => $tree->provider("<?php\n\nnamespace {$tree->root}Providers;\n\nclass ProtectorPolicyServiceProvider\n{\n    public function boot(): void\n    {\n"),
        'a provider file that holds another class' => $tree->provider("<?php\n\nnamespace {$tree->root}Providers;\n\nclass SomethingElse\n{\n}\n"),
    };

    $registration = finProtectorRegistration($tree);

    if (in_array($case, ['no bootstrap/providers.php', 'a list the editor cannot read', 'a list that does not parse'], true)) {
        // The provider's file is still planned: a file that is not listed harms nothing, and the run prints the entry to add.
        expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Due)])
            ->and($registration->providerResult)->toBe(app(ProviderText::class)->newFile($tree->providerClass(), $registration->registrations))
            ->and($registration->entry)->toBe(RegistrationState::Blocked)
            ->and($registration->listResult)->toBeNull()
            ->and($registration->writes())->toBeTrue()
            ->and($registration->bringsIntoForce($media))->toBeFalse()
            ->and($registration->noList())->toBe($case === 'no bootstrap/providers.php')
            ->and($registration->listFile)->toBe($case === 'no bootstrap/providers.php' ? null : $tree->path('bootstrap/providers.php'));

        if ($case === 'a list that does not parse') {
            expect($registration->entryReason)->toStartWith('bootstrap/providers.php does not parse: ');
        } else {
            expect($registration->entryReason)->toBe($case === 'no bootstrap/providers.php' ? 'there is no bootstrap/providers.php' : 'bootstrap/providers.php does not return one plain list');
        }

        return;
    }

    // The call cannot be written: no content for the provider, and no entry for a provider this run puts nothing into.
    expect(finProtectorLineStates($registration))->toBe([$media => 'blocked'])
        ->and($registration->of($media)?->policy)->toBe($policy)
        ->and($registration->providerExists)->toBeTrue()
        ->and($registration->providerResult)->toBeNull()
        ->and($registration->entry)->toBeNull()
        ->and($registration->listResult)->toBeNull()
        ->and($registration->writes())->toBeFalse()
        ->and($registration->bringsIntoForce($media))->toBeFalse();

    match ($case) {
        'a boot() that returns before its end' => expect($registration->of($media)?->reason)->toBe($provider.': boot() returns before its end'),
        'a provider file that does not parse' => expect($registration->of($media)?->reason)->toStartWith($provider.' does not parse: '),
        'a provider file that holds another class' => expect($registration->of($media)?->reason)->toBe($provider.': no class '.$tree->providerClass().' in the file'),
    };
})->with([
    'no bootstrap/providers.php',
    'a list the editor cannot read',
    'a list that does not parse',
    'a boot() that returns before its end',
    'a provider file that does not parse',
    'a provider file that holds another class',
]);

it('blocks the call where the app\'s namespace is not known, since there is no provider to plan', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $policy = $tree->root.'Policies\\PostPolicy';

    $tree->resource($post, only: ['viewAny']);

    // A host's own guess that does not reach the generated class, so the app model needs a call.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    // Composer maps nothing to the app folder: the layout knows no namespace for a provider.
    app()->instance(HostLayout::class, new HostLayout(
        basePath: $tree->path(),
        appPath: $tree->path('app'),
        appNamespace: null,
        vendorPaths: [$tree->path('vendor')],
        providersPath: $tree->path('bootstrap/providers.php'),
    ));

    $registration = finProtectorRegistration($tree);

    expect($registration->registrations)->toEqual([new Registration($post, $policy, RegistrationState::Blocked, reason: 'the app\'s root namespace could not be read')])
        ->and($registration->providerClass)->toBeNull()
        ->and($registration->providerFile)->toBeNull()
        ->and($registration->providerResult)->toBeNull()
        ->and($registration->entry)->toBeNull()
        ->and($registration->writes())->toBeFalse();
});

it('blocks beforehand what the writer would refuse', function (string $case): void {
    if (finProtectorRunsAsRoot()) {
        test()->markTestSkipped('root can write a read-only file and into a read-only folder, so the writer has nothing to refuse.');
    }

    [$tree, $media, $policy] = finProtectorMediaTree();

    if ($case === 'a provider file that is read-only') {
        chmod($tree->provider(finProtectorProviderCode($tree, "        \$this->loadViewsFrom(__DIR__, 'shop');\n")), 0440);
    } elseif ($case === 'no provider file, and a provider folder that is read-only') {
        chmod($tree->path('app/Providers'), 0555);
    } else {
        chmod($tree->path('bootstrap/providers.php'), 0440);
    }

    $registration = finProtectorRegistration($tree);

    if ($case === 'a list that is read-only') {
        // The provider is planned, the entry is not: the dry run prints what the real run would be refused.
        expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Due)])
            ->and($registration->providerResult)->toBe(app(ProviderText::class)->newFile($tree->providerClass(), $registration->registrations))
            ->and($registration->entry)->toBe(RegistrationState::Blocked)
            ->and($registration->entryReason)->toBe('the file is not writable')
            ->and($registration->noList())->toBeFalse()
            ->and($registration->listResult)->toBeNull()
            ->and($registration->bringsIntoForce($media))->toBeFalse();

        return;
    }

    expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Blocked, reason: $case === 'a provider file that is read-only' ? 'the file is not writable' : 'the folder is not writable')])
        ->and($registration->providerResult)->toBeNull()
        ->and($registration->entry)->toBeNull()
        ->and($registration->listResult)->toBeNull()
        ->and($registration->writes())->toBeFalse()
        ->and($registration->bringsIntoForce($media))->toBeFalse();
})->with([
    'a provider file that is read-only',
    'no provider file, and a provider folder that is read-only',
    'a list that is read-only',
]);

// ---- who waits ------------------------------------------------------------------------------------------------------

it('says which models wait, and for what', function (string $case, array $waits): void {
    [$tree, $media, $mediaPolicy] = finProtectorMediaTree();
    $post = $tree->model('Models\\Post');
    $postPolicy = $tree->root.'Policies\\PostPolicy';

    $tree->resource($post, only: ['viewAny', 'view']);

    $config = 'the config is cached: run php artisan config:cache';
    $map = 'the class map is authoritative: run composer dump-autoload';

    $cached = in_array($case, [
        'the config is cached and does not list the provider',
        'both hold',
        'the call is blocked',
        'the list cannot be read',
        'the application has the provider loaded',
    ], true);

    $authoritative = in_array($case, [
        'a loader is authoritative and no map holds the new classes',
        'the map holds the policies\' classes and lacks the provider\'s',
        'the map holds all three',
        'both hold',
        'a later run',
        'the call is blocked and the map lacks the policy\'s class',
        'the application has the provider loaded',
    ], true);

    if ($cached) {
        $tree->cachedConfig(listsProvider: false);
    }

    if ($case === 'the config is cached and lists the provider') {
        // A later run adds a call to a provider that was listed when the config was cached.
        $tree->provider(finProtectorProviderCode($tree, "        Gate::policy(\\Acme\\Audit\\Entry::class, \\App\\Policies\\EntryPolicy::class);\n"));
        $tree->providers(finProtectorListWithEntry($tree));
        $tree->cachedConfig(listsProvider: true);
    }

    if (in_array($case, ['the call is blocked', 'the call is blocked and the map lacks the policy\'s class'], true)) {
        $tree->provider(finProtectorProviderCode($tree, "        if (! \$this->app->isLocal()) {\n            return;\n        }\n"));
    }

    if ($case === 'the list cannot be read') {
        $tree->providers("<?php\n\nreturn array_merge([\n    {$tree->root}Providers\\AppServiceProvider::class,\n], []);\n");
    }

    if ($case === 'the application has the provider loaded') {
        $tree->loadedProvider();
    }

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$media => PlanAction::Create, $post => PlanAction::Create]);

    if ($case === 'a later run') {
        // Everything is written: both policies, the call and the entry. This process looked for the classes before their files were there, as an authoritative loader does on every run until its map is built again.
        foreach ($plans as $plan) {
            $tree->file(substr((string) $plan->file, strlen($tree->path()) + 1), (string) $plan->result);
        }

        $tree->provider(app(ProviderText::class)->newFile($tree->providerClass(), [new Registration($media, $mediaPolicy, RegistrationState::Due)]));
        $tree->providers(finProtectorListWithEntry($tree));

        app(PermissionRegistry::class)->forget();

        $plans = finProtectorPlans($tree);

        expect(finProtectorActions($plans))->toBe([$media => PlanAction::Keep, $post => PlanAction::Keep])
            ->and($plans[0]->gave)->toBeNull()
            ->and($plans[1]->gave)->toBeNull();
    }

    $loader = new ClassLoader('/srv/fin-protector-authoritative/vendor');
    $loader->setClassMapAuthoritative(true);

    // The map is filled after the policy plans are made: a loader whose map names a file that is not there yet would warn when Laravel looks for the class.
    $held = match ($case) {
        'the map holds the policies\' classes and lacks the provider\'s', 'the application has the provider loaded' => [$mediaPolicy, $postPolicy],
        'the map holds all three' => [$mediaPolicy, $postPolicy, $tree->providerClass()],
        default => [],
    };

    $loader->addClassMap(array_fill_keys($held, $tree->path('app/held.php')));

    if ($authoritative) {
        $loader->register();
    }

    try {
        $registration = finProtectorRegistration($tree, $plans);
    } finally {
        $loader->unregister();
    }

    $expected = [];

    foreach ($waits as $model => $phrases) {
        $expected[$model === 'media' ? $media : $post] = array_map(static fn (string $phrase): string => $phrase === 'map' ? $map : $config, $phrases);
    }

    expect($registration->waiting)->toBe($expected);

    // What the plan does for the package's model, in each case.
    expect($registration->of($media)?->state->value)->toBe(match ($case) {
        'a later run' => 'there',
        'the call is blocked', 'the call is blocked and the map lacks the policy\'s class' => 'blocked',
        default => 'due',
    })
        ->and($registration->of($post))->toBeNull()
        ->and($registration->entry?->value)->toBe(match ($case) {
            'the config is cached and lists the provider', 'a later run', 'the application has the provider loaded' => 'there',
            'the call is blocked', 'the call is blocked and the map lacks the policy\'s class' => null,
            'the list cannot be read' => 'blocked',
            default => 'due',
        });
})->with([
    'the config is cached and does not list the provider' => ['the config is cached and does not list the provider', ['media' => ['config']]],
    'the config is cached and lists the provider' => ['the config is cached and lists the provider', []],
    'a loader is authoritative and no map holds the new classes' => ['a loader is authoritative and no map holds the new classes', ['media' => ['map'], 'post' => ['map']]],
    'the map holds the policies\' classes and lacks the provider\'s' => ['the map holds the policies\' classes and lacks the provider\'s', ['media' => ['map']]],
    'the map holds all three' => ['the map holds all three', []],
    'both hold: both phrases, the class map first' => ['both hold', ['media' => ['map', 'config'], 'post' => ['map']]],
    'a later run: everything is written and the map still lacks the classes' => ['a later run', ['media' => ['map'], 'post' => ['map']]],
    'the call is blocked: nothing is written for the model' => ['the call is blocked', []],
    'the list cannot be read: the provider is not listed by this run' => ['the list cannot be read', []],
    'the call is blocked and the map lacks the policy\'s class: the policy still waits for its own class' => ['the call is blocked and the map lacks the policy\'s class', ['media' => ['map'], 'post' => ['map']]],
    'the application has the provider loaded: neither phrase on the provider\'s account' => ['the application has the provider loaded', []],
]);

it('does not hold a model back on the provider\'s account where its own call is blocked, beside a call that is there', function (): void {
    [$tree, $media, $mediaPolicy] = finProtectorMediaTree();
    $video = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Video');

    $tree->resource($video, only: ['viewAny']);

    // The provider holds the first model's call, returns before its end, and is listed nowhere: the cached config does not know it.
    $tree->provider(finProtectorProviderCode($tree, finProtectorCallLines($media, $mediaPolicy)."\n        if (! \$this->app->isLocal()) {\n            return;\n        }\n"));
    $tree->cachedConfig(listsProvider: false);

    $registration = finProtectorRegistration($tree);

    expect(finProtectorLineStates($registration))->toBe([$media => 'there', $video => 'blocked'])
        ->and($registration->of($video)?->reason)->toBe('app/Providers/ProtectorPolicyServiceProvider.php: boot() returns before its end')
        ->and($registration->providerResult)->toBeNull()
        // The entry is due on the first model's account, and this run brings that policy into force.
        ->and($registration->entry)->toBe(RegistrationState::Due)
        ->and($registration->listResult)->toBe(finProtectorListWithEntry($tree))
        ->and($registration->bringsIntoForce($media))->toBeTrue()
        ->and($registration->bringsIntoForce($video))->toBeFalse()
        // Only the model whose call is there waits for the config: nothing is written for the other.
        ->and($registration->waiting)->toBe([$media => [RegistrationPlan::WAITS_FOR_CONFIG]]);
});

it('holds the two waiting phrases once, as the plan\'s constants', function (): void {
    expect(RegistrationPlan::WAITS_FOR_CLASS_MAP)->toBe('the class map is authoritative: run composer dump-autoload')
        ->and(RegistrationPlan::WAITS_FOR_CONFIG)->toBe('the config is cached: run php artisan config:cache')
        ->and(RegistrationPlan::NO_LIST)->toBe('there is no bootstrap/providers.php');
});

// ---- it reads only, and what it never names -------------------------------------------------------------------------

it('reads only', function (): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    $provider = $tree->provider(finProtectorProviderCode($tree, "        \$this->loadViewsFrom(__DIR__, 'shop');\n"));
    $source = (string) file_get_contents($provider);
    $list = (string) file_get_contents($tree->path('bootstrap/providers.php'));

    $plans = finProtectorPlans($tree);
    $before = $tree->hash();

    $registration = app(RegistrationPlanner::class)->plan($plans);

    // A provider to add to and a list to add to: both are planned, and neither is touched.
    expect($registration->providerResult)->not->toBeNull()->not->toBe($source)
        ->and($registration->listResult)->not->toBeNull()->not->toBe($list)
        ->and($registration->writes())->toBeTrue()
        ->and($tree->hash())->toBe($before)
        ->and(file_get_contents($provider))->toBe($source)
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe($list)
        ->and(file_exists($tree->path('app/Policies')))->toBeFalse()
        ->and(array_values(array_diff((array) scandir($tree->path('app/Providers')), ['.', '..'])))->toBe(['ProtectorPolicyServiceProvider.php'])
        ->and(array_values(array_diff((array) scandir($tree->path('bootstrap')), ['.', '..'])))->toBe(['providers.php'])
        // Asked twice, it plans the same.
        ->and(app(RegistrationPlanner::class)->plan($plans))->toEqual($registration)
        ->and(class_exists($policy, false))->toBeFalse()
        ->and(class_exists($tree->providerClass(), false))->toBeFalse();
});

it('never names the host\'s AppServiceProvider', function (): void {
    [$tree, $media, $policy] = finProtectorMediaTree();

    // The host's own provider registers nothing for the model.
    $own = $tree->provider("<?php\n\nnamespace {$tree->root}Providers;\n\nuse Illuminate\\Support\\ServiceProvider;\n\nclass AppServiceProvider extends ServiceProvider\n{\n    public function boot(): void\n    {\n        //\n    }\n}\n", 'AppServiceProvider');

    $plans = finProtectorPlans($tree);
    $registration = finProtectorRegistration($tree, $plans);

    // The line goes into the provider of the generator's own, and the plan names no other file of app/Providers.
    expect($registration->registrations)->toEqual([new Registration($media, $policy, RegistrationState::Due)])
        ->and($registration->providerFile)->toBe($tree->path('app/Providers/ProtectorPolicyServiceProvider.php'))
        ->and($registration->providerClass)->toBe($tree->providerClass())
        ->and($registration->providerSource)->toBeNull()
        ->and($registration->providerResult)->not->toContain('AppServiceProvider')
        ->and($registration->listFile)->toBe($tree->path('bootstrap/providers.php'));

    // The host's own provider is not read either: with a text PHP cannot parse in its place, the plan is the same.
    file_put_contents($own, "<?php\n\nclass {\n");

    expect(finProtectorRegistration($tree, $plans))->toEqual($registration);

    // And no file the planner is made of spells its name.
    foreach ([RegistrationPlanner::class, RegistrationPlan::class, Registration::class, ProviderText::class, HostLayout::class] as $class) {
        expect((string) file_get_contents((string) (new ReflectionClass($class))->getFileName()))->not->toContain('AppServiceProvider');
    }
});

// ---- the plan itself ------------------------------------------------------------------------------------------------

it('makes a copy of a registration plan and of a line with named fields changed, and names the four states', function (): void {
    $line = new Registration('Acme\\Media\\Models\\Media', 'App\\Policies\\Vendor\\Media\\MediaPolicy', RegistrationState::Due);
    $blocked = $line->with(state: RegistrationState::Blocked, reason: 'the file is not writable');

    expect($blocked)->not->toBe($line)
        ->and($blocked->model)->toBe('Acme\\Media\\Models\\Media')
        ->and($blocked->policy)->toBe('App\\Policies\\Vendor\\Media\\MediaPolicy')
        ->and($blocked->state)->toBe(RegistrationState::Blocked)
        ->and($blocked->reason)->toBe('the file is not writable')
        ->and($line->state)->toBe(RegistrationState::Due)
        ->and($line->reason)->toBeNull();

    $plan = new RegistrationPlan(
        registrations: [$line],
        providerClass: 'App\\Providers\\ProtectorPolicyServiceProvider',
        providerFile: '/srv/shop/app/Providers/ProtectorPolicyServiceProvider.php',
        providerResult: '<?php // the provider',
        listFile: '/srv/shop/bootstrap/providers.php',
        entry: RegistrationState::Due,
        listSource: '<?php // the list',
        listResult: '<?php // the list and the entry',
        waiting: ['Acme\\Media\\Models\\Media' => [RegistrationPlan::WAITS_FOR_CONFIG]],
    );

    $went = $plan->with(registrations: [$blocked], providerResult: null, entry: RegistrationState::Blocked, entryReason: 'the file is not writable', listResult: null);

    expect($went)->not->toBe($plan)
        ->and($went->registrations)->toBe([$blocked])
        ->and($went->providerClass)->toBe($plan->providerClass)
        ->and($went->providerFile)->toBe($plan->providerFile)
        ->and($went->listFile)->toBe($plan->listFile)
        ->and($went->listSource)->toBe('<?php // the list')
        ->and($went->waiting)->toBe($plan->waiting)
        ->and($went->writes())->toBeFalse()
        ->and($went->bringsIntoForce('Acme\\Media\\Models\\Media'))->toBeFalse()
        ->and($went->noList())->toBeFalse()
        ->and($plan->writes())->toBeTrue()
        ->and($plan->bringsIntoForce('Acme\\Media\\Models\\Media'))->toBeTrue()
        ->and($plan->with(providerResult: null)->writes())->toBeTrue()
        ->and($plan->with(providerResult: null, listResult: null)->writes())->toBeFalse()
        ->and($plan->with(entry: RegistrationState::Blocked, entryReason: RegistrationPlan::NO_LIST)->noList())->toBeTrue();

    // What brings a policy into force: a due call in a provider that is or gets listed, or a call that is there in a provider this run lists.
    $states = static fn (RegistrationState $call, ?RegistrationState $entry): bool => $plan->with(registrations: [$line->with(state: $call)], entry: $entry)->bringsIntoForce('\\acme\\media\\models\\media');

    expect($states(RegistrationState::Due, RegistrationState::Due))->toBeTrue()
        ->and($states(RegistrationState::Due, RegistrationState::There))->toBeTrue()
        ->and($states(RegistrationState::Due, RegistrationState::Blocked))->toBeFalse()
        ->and($states(RegistrationState::Due, null))->toBeFalse()
        ->and($states(RegistrationState::There, RegistrationState::Due))->toBeTrue()
        ->and($states(RegistrationState::There, RegistrationState::There))->toBeFalse()
        ->and($states(RegistrationState::There, RegistrationState::Blocked))->toBeFalse()
        ->and($states(RegistrationState::Another, RegistrationState::Due))->toBeFalse()
        ->and($states(RegistrationState::Blocked, RegistrationState::Due))->toBeFalse();

    expect(array_map(static fn (RegistrationState $state): string => $state->value, RegistrationState::cases()))->toBe(['due', 'there', 'another', 'blocked']);
});

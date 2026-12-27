<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\RegistrationState;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Generator\PolicyOwner;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\PolicyTargets;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use Illuminate\Auth\Access\Gate as GateImplementation;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\PermissionRegistrar;

/**
 * The policy file an earlier generator left for a model, registered by
 * nothing since that generator is gone: whose policy it is, that a run
 * registers it as it is and adds what it lacks, and where a run leaves it
 * alone and writes a fresh policy.
 *
 * Every test builds a host's project in a tree of its own. Such a file is a
 * class in the tree's app/Policies that extends nothing, uses Laravel's own
 * trait for policies and types its record parameters. The fresh process a
 * run starts is faked by its pattern; the lint the writer runs over a
 * changed file stays a real process. A test pins the lines it is about and
 * their order, not a run's whole output.
 */

/**
 * A policy as an earlier generator left it: the traits given, the acting
 * user typed as the base user class under its alias, the record typed by an
 * import, and one method per key. $traits are full names; $heritage follows
 * the class's name.
 *
 * @param  array<string, string>  $keys  method name => key
 * @param  list<string>  $traits
 */
function finProtectorOldCode(string $class, string $model, array $keys, array $traits = [HandlesAuthorization::class], string $heritage = ''): string
{
    $short = static fn (string $name): string => substr($name, (int) strrpos('\\'.$name, '\\'));
    $record = $short($model);
    $methods = [];

    foreach ($keys as $name => $key) {
        $taken = in_array($name, ['viewAny', 'create', 'deleteAny'], true) ? '' : ", {$record} \$record";

        $methods[] = "    public function {$name}(AuthUser \$authUser{$taken}): bool\n    {\n        return \$authUser->can(".var_export($key, true).");\n    }";
    }

    return "<?php\n\ndeclare(strict_types=1);\n\nnamespace ".substr($class, 0, (int) strrpos($class, '\\')).";\n\n"
        .implode('', array_map(static fn (string $import): string => "use {$import};\n", [$model, ...$traits, BaseUser::class.' as AuthUser']))
        ."\nclass ".$short($class).($heritage === '' ? '' : ' '.$heritage)."\n{\n"
        .($traits === [] ? '' : '    use '.implode(', ', array_map($short, $traits)).";\n\n")
        .implode("\n\n", $methods)."\n}\n";
}

/**
 * A tree with a package's model, its resource, and the policy an earlier
 * generator left for the model in app/Policies, which nothing registers.
 * The old policy has the methods named in $has, each with the key the
 * registry gives its ability.
 *
 * @param  list<string>  $abilities  the default abilities the resource keeps
 * @param  list<string>  $has
 * @param  list<string>  $add  abilities of the resource's own
 *
 * @return array{0: HostTree, 1: class-string, 2: string, 3: string, 4: array<string, string>} the tree, the model, the old policy's class, its file, and the resource's keys
 */
function finProtectorOldHost(array $abilities = ['viewAny', 'view', 'update'], array $has = ['viewAny', 'view'], array $add = []): array
{
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($media, only: $abilities, add: $add));
    $class = $tree->root.'Policies\\MediaPolicy';
    $file = $tree->policy('Policies\\MediaPolicy', finProtectorOldCode($class, $media, array_intersect_key($keys, array_flip($has))));

    return [$tree, $media, $class, $file, $keys];
}

/**
 * The same tree with an old policy that cannot be read whole while it is
 * not loaded: it uses a trait of the tree's own, such a trait that has the
 * short name of Laravel's, Laravel's trait and one more, or extends a class
 * of the tree. The resource declares viewAny, view, update and delete; the
 * old policy writes viewAny and view, and what it uses or extends has
 * delete.
 *
 * @return array{0: HostTree, 1: class-string, 2: string, 3: string, 4: array<string, string>}
 */
function finProtectorOldRefusedHost(string $case): array
{
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($media, only: ['viewAny', 'view', 'update', 'delete']));
    $inherited = ['delete' => $keys['delete']];
    $class = $tree->root.'Policies\\MediaPolicy';

    [$traits, $heritage] = match ($case) {
        'another trait' => [[finProtectorOldOwnTrait($tree, $media, $inherited)], ''],
        'another trait that is named as Laravel\'s is' => [[finProtectorOldOwnTrait($tree, $media, $inherited, 'HandlesAuthorization')], ''],
        'Laravel\'s trait and one more' => [[HandlesAuthorization::class, finProtectorOldOwnTrait($tree, $media, $inherited)], ''],
        'a parent class' => [[HandlesAuthorization::class], 'extends '.substr(finProtectorOldBase($tree, $media, $inherited), strlen($tree->root.'Policies\\'))],
    };

    $file = $tree->policy('Policies\\MediaPolicy', finProtectorOldCode($class, $media, ['viewAny' => $keys['viewAny'], 'view' => $keys['view']], $traits, $heritage));

    return [$tree, $media, $class, $file, $keys];
}

/**
 * A trait of the tree's own with the methods given, under the short name
 * given. Returns its full name.
 *
 * @param  array<string, string>  $keys
 */
function finProtectorOldOwnTrait(HostTree $tree, string $model, array $keys, string $short = 'DeletesRecords'): string
{
    $trait = $tree->root.'Policies\\Concerns\\'.$short;

    $tree->policy('Policies\\Concerns\\'.$short, str_replace('class '.$short, 'trait '.$short, finProtectorOldCode($trait, $model, $keys, [])));

    return $trait;
}

/**
 * A class of the tree for a policy to extend, with the methods given.
 * Returns its full name.
 *
 * @param  array<string, string>  $keys
 */
function finProtectorOldBase(HostTree $tree, string $model, array $keys): string
{
    $base = $tree->root.'Policies\\BasePolicy';

    $tree->policy('Policies\\BasePolicy', finProtectorOldCode($base, $model, $keys, []));

    return $base;
}

/**
 * A tree with a model of the app, its resource, a policy guess of the
 * host's own that gives neither the old class nor the target's, and the old
 * policy in another folder of app/Policies, complete.
 *
 * @return array{0: HostTree, 1: class-string, 2: string, 3: string} the tree, the model, the old policy's class and its file
 */
function finProtectorOldAppHost(): array
{
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');
    $resource = $tree->resource($post, only: ['viewAny', 'view']);

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $old = $tree->root.'Policies\\News\\PostPolicy';
    $file = $tree->policy('Policies\\News\\PostPolicy', finProtectorOldCode($old, $post, finProtectorKeysOf($tree, $resource)));

    return [$tree, $post, $old, $file];
}

/**
 * A Gate of a class of the host's own that hands every call on to
 * Laravel's: it answers as Laravel's does, and is no instance of it.
 */
function finProtectorOldForeignGate(): void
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

/**
 * What the fresh process says where Laravel has each policy in force for
 * its model, from the policy's own file. Read when the process starts, so
 * every method the run wrote counts as callable.
 *
 * @param  array<string, array{0: string, 1: string}>  $policies  model => the policy's class and its file
 *
 * @return Closure(): string
 */
function finProtectorOldInForce(array $policies): Closure
{
    return static function () use ($policies): string {
        $lines = '';

        foreach ($policies as $model => [$class, $file]) {
            $lines .= finProtectorStateFor($model, $class, $file);
        }

        return $lines.finProtectorStateDone();
    };
}

/**
 * What the next process has after a run that registered: a loader that
 * remembers nothing, a registry that reads again, and the calls of the
 * provider the run wrote, made.
 */
function finProtectorOldNextProcess(HostTree $tree): void
{
    $provider = $tree->path('app/Providers/ProtectorPolicyServiceProvider.php');

    // A file that is not there cannot be required: the test ends here then.
    expect(is_file($provider))->toBeTrue('the run before wrote no provider');

    finProtectorNewProcess($tree);

    require_once $provider;

    app()->register($tree->providerClass());
}

/**
 * One call as the generator writes it into the provider's boot().
 */
function finProtectorOldCall(string $model, string $policy): string
{
    return "        Gate::policy(\n            \\{$model}::class,\n            \\{$policy}::class,\n        );\n";
}

/**
 * Whether the tree's provider list names the generator's provider.
 */
function finProtectorOldListed(HostTree $tree): bool
{
    return in_array($tree->providerClass(), (array) require $tree->path('bootstrap/providers.php'), true);
}

/**
 * The lines of a run that begin with one of the first words given, in the
 * run's order.
 *
 * @param  list<string>  $lines
 *
 * @return list<string>
 */
function finProtectorOldLines(array $lines, string ...$words): array
{
    return array_values(array_filter($lines, static function (string $line) use ($words): bool {
        foreach ($words as $word) {
            if (str_starts_with($line, $word.' ')) {
                return true;
            }
        }

        return false;
    }));
}

/**
 * The method a run adds for update, as the plan holds it.
 */
function finProtectorOldUpdate(string $key, string $record = 'media', string $model = 'Media'): string
{
    return "public function update(AuthUser \$authUser, {$model} \${$record}): bool\n{\n    return \$authUser->can(".var_export($key, true).");\n}";
}

/**
 * A file with one method added at the end of its class, and every other
 * byte as it was.
 */
function finProtectorOldWith(string $source, string $method): string
{
    return substr($source, 0, -3)."\n\n".finProtectorIndented($method)."\n}\n";
}

// ---- whose policy the file is ---------------------------------------------------------------------------------------

it('says whose policy an old file is from what its own methods take', function (string $head, string $methods, string $expected): void {
    $tree = HostTree::make();
    $model = "Acme{$tree->id}\\Media\\Models\\Media";
    $class = $tree->root.'Policies\\MediaPolicy';

    $fill = static fn (string $text): string => strtr($text, ['{model}' => $model, '{models}' => "Acme{$tree->id}\\Media\\Models", '{lower}' => strtolower($model)]);

    $file = $tree->policy('Policies\\MediaPolicy', "<?php\n\nnamespace {$tree->root}Policies;\n\n".$fill($head)."\nclass MediaPolicy\n{\n    use HandlesAuthorization;\n\n".$fill($methods)."}\n");
    $before = $tree->hash();

    expect(finProtectorLint((string) file_get_contents($file)))->toBe('ok')
        ->and(app(PolicyOwner::class)->takes($file, $class, $model))->toBe($expected)
        // The file is read as text: the class is not loaded, and nothing is written.
        ->and(class_exists($class, false))->toBeFalse()
        ->and($tree->hash())->toBe($before);
})->with([
    'takes: an import, as an earlier generator wrote it' => ["use {model};\nuse Illuminate\\Auth\\Access\\HandlesAuthorization;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n", "    public function viewAny(AuthUser \$authUser): bool { return true; }\n    public function view(AuthUser \$authUser, Media \$media): bool { return true; }\n    public function update(AuthUser \$authUser, Media \$media): bool { return true; }\n", 'takes'],
    'takes: the full name' => ['', "    public function view(\$user, \\{model} \$media): bool { return true; }\n", 'takes'],
    'takes: an alias' => ["use {model} as Item;\n", "    public function view(\$user, Item \$media): bool { return true; }\n", 'takes'],
    'takes: a namespace alias' => ["use {models};\n", "    public function view(\$user, Models\\Media \$media): bool { return true; }\n", 'takes'],
    'takes: nullable' => ["use {model};\n", "    public function view(\$user, ?Media \$media = null): bool { return true; }\n", 'takes'],
    'takes: a union with null' => ["use {model};\n", "    public function view(\$user, Media|null \$media): bool { return true; }\n", 'takes'],
    'takes: another case of the name' => ["use {lower};\n", "    public function view(\$user, media \$media): bool { return true; }\n", 'takes'],
    'takes: an attribute and a reference' => ["use {model};\n", "    public function view(#[SensitiveParameter] \$user, #[Other(Media::class)] Media &\$media): bool { return true; }\n", 'takes'],
    'takes: a third parameter of another class is not the record' => ["use {model};\nuse App\\Models\\Tag;\n", "    public function attachTag(\$user, Media \$media, Tag \$tag): bool { return true; }\n", 'takes'],
    'takes: the user typed otherwise is not the record' => ["use {model};\nuse App\\Models\\User;\n", "    public function view(User \$user, Media \$media): bool { return true; }\n", 'takes'],
    'takes: private and static methods are not asked' => ["use {model};\nuse App\\Models\\Post;\n", "    public function view(\$user, Media \$media): bool { return true; }\n    private function helper(\$user, Post \$post): bool { return true; }\n    public static function make(\$user, Post \$post): bool { return true; }\n", 'takes'],
    'another: a moved model, the old class' => ["use App\\Models\\Media;\n", "    public function view(\$user, Media \$media): bool { return true; }\n", 'another'],
    'another: the same short name in the policy\'s own namespace' => ['', "    public function view(\$user, Media \$media): bool { return true; }\n", 'another'],
    'another: two models' => ["use {model};\nuse App\\Models\\Post;\n", "    public function view(\$user, Media \$media): bool { return true; }\n    public function update(\$user, Post \$post): bool { return true; }\n", 'another'],
    'another: a union of two classes' => ["use {model};\nuse App\\Models\\Post;\n", "    public function view(\$user, Media|Post \$media): bool { return true; }\n", 'another'],
    'another: the base model class' => ["use Illuminate\\Database\\Eloquent\\Model;\n", "    public function view(\$user, Model \$record): bool { return true; }\n", 'another'],
    'untold: no type' => ['', "    public function view(\$user, \$media): bool { return true; }\n", 'untold'],
    'untold: only methods with no record' => ['', "    public function viewAny(\$user): bool { return true; }\n    public function create(\$user): bool { return true; }\n", 'untold'],
    'untold: a built-in type' => ['', "    public function view(\$user, object \$media): bool { return true; }\n", 'untold'],
]);

it('says nothing is told by a file that cannot be read or holds no class of that name', function (string $case): void {
    $tree = HostTree::make();
    $model = "Acme{$tree->id}\\Media\\Models\\Media";
    $class = $tree->root.'Policies\\MediaPolicy';
    $code = finProtectorOldCode($class, $model, ['view' => 'media.view']);

    $file = match ($case) {
        'a file that is not there' => $tree->path('app/Policies/MediaPolicy.php'),
        'a file that does not parse' => $tree->policy('Policies\\MediaPolicy', substr($code, 0, -2)),
        'a file that holds another class' => $tree->policy('Policies\\MediaPolicy', str_replace('class MediaPolicy', 'class OtherPolicy', $code)),
        'a trait of that name' => $tree->policy('Policies\\MediaPolicy', str_replace('class MediaPolicy', 'trait MediaPolicy', $code)),
    };

    // The control: the same text, whole, in a file of its own, takes the model.
    $whole = $tree->policy('Policies\\Whole\\MediaPolicy', str_replace("{$tree->root}Policies;", "{$tree->root}Policies\\Whole;", $code));

    expect(app(PolicyOwner::class)->takes($whole, $tree->root.'Policies\\Whole\\MediaPolicy', $model))->toBe('takes')
        ->and(app(PolicyOwner::class)->takes($file, $class, $model))->toBe('untold')
        ->and(class_exists($class, false))->toBeFalse();
})->with([
    'a file that is not there',
    'a file that does not parse',
    'a file that holds another class',
    'a trait of that name',
]);

it('lists every file left behind for a model, in path order', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $target = app(PolicyTargets::class)->for($media);

    $left = static fn (string $name): string => $tree->policy($name, finProtectorOldCode($tree->root.$name, $media, []));

    // Two folders of app/Policies that each hold a file of the model's policy name.
    $flat = $left('Policies\\MediaPolicy');
    $legacy = $left('Policies\\Legacy\\MediaPolicy');

    // What leftBehind() leaves out: the target's own file, a file whose class is registered, and a file that does not parse.
    $tree->policy((string) $target->class, finProtectorOldCode((string) $target->class, $media, []));
    $left('Policies\\Shared\\MediaPolicy');
    $tree->policy('Policies\\Broken\\MediaPolicy', "<?php\n\nnamespace {$tree->root}Policies\\Broken;\n\nclass MediaPolicy {\n");

    Gate::policy($tree->root.'Models\\Archive\\Entry', $tree->root.'Policies\\Shared\\MediaPolicy');

    $owner = app(PolicyOwner::class);

    expect(is_file((string) $target->file))->toBeTrue()
        ->and($owner->leftBehindAll($media, $target))->toBe([$legacy, $flat])
        // The first of them, as before.
        ->and($owner->leftBehind($media, $target))->toBe($legacy)
        ->and($owner->leftBehindAll($tree->root.'Models\\Invoice', app(PolicyTargets::class)->for($tree->root.'Models\\Invoice')))->toBe([])
        ->and(class_exists($tree->root.'Policies\\MediaPolicy', false))->toBeFalse()
        ->and(class_exists($tree->root.'Policies\\Legacy\\MediaPolicy', false))->toBeFalse();
});

// ---- registered as it is --------------------------------------------------------------------------------------------

it('registers an old file whose methods take the model, writes no second file and prints no Looks moved line', function (): void {
    [$tree, $media, $old, $file] = finProtectorOldHost(['viewAny', 'view'], ['viewAny', 'view']);

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $source = (string) file_get_contents($file);

    $plan = finProtectorPlanFor($tree, $media);

    // The plan is the one of the model's own policy that sits elsewhere, on the old file.
    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->policy)->toBe($old)
        ->and($plan->file)->toBe($file)
        ->and($plan->gave)->toBeNull()
        ->and($plan->notes)->toBe([])
        ->and($plan->warnings)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and($plan->notInForce)->toBe("not in force: Laravel gives no policy for {$media}")
        ->and(class_exists($old, false))->toBeFalse();

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$old, $file]]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Registered', 'Listed', 'Created', 'Added', 'Skipped', 'Looks moved'))->toBe([
            "Registered {$media} {$old} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
        ])
        ->and(implode("\n", $lines))->not->toContain('would normally sit at')
        // Registered and in force, with every method there: nothing about the model is left to look at.
        ->and((string) end($lines))->toStartWith('1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.')->not->toContain(' to look at.')
        ->and(file_get_contents($file))->toBe($source)
        ->and(file_exists($tree->path('app/Policies/Vendor')))->toBeFalse()
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorOldCall($media, $old))
        ->and(finProtectorOldListed($tree))->toBeTrue();

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('registers an old file for an app model under a host\'s own guess that does not give it', function (): void {
    [$tree, $post, $old, $file] = finProtectorOldAppHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $source = (string) file_get_contents($file);

    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$post => [$old, $file]]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Registered', 'Listed', 'Created', 'Looks moved'))->toBe([
            "Registered {$post} {$old} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
        ])
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorOldCall($post, $old))
        ->and(file_get_contents($file))->toBe($source)
        ->and(file_exists($tree->path('app/Policies/Blog/PostPolicy.php')))->toBeFalse();
});

it('registers an old file for an app model where the host\'s guess cannot be read', function (): void {
    [$tree, $post, $old, $file] = finProtectorOldAppHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    // The host keeps a Gate of its own class around Laravel's: the guess cannot be read from it.
    finProtectorOldForeignGate();

    expect(Gate::getFacadeRoot())->not->toBeInstanceOf(GateImplementation::class);

    $plans = finProtectorPlans($tree);
    $registration = app(RegistrationPlanner::class)->plan($plans);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->policy)->toBe($old)
        ->and($plans[0]->file)->toBe($file)
        ->and($registration->of($post)?->policy)->toBe($old)
        ->and($registration->of($post)?->state)->toBe(RegistrationState::Due)
        // What the plan holds for a run that asks for more: the guess was not read. The old file keeps its line all the same.
        ->and($registration->asides)->toBe(['the host\'s policy guess could not be read'])
        ->and($registration->unread)->toBe([]);

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$post => [$old, $file]]));

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Registered', 'Created', 'Looks moved'))->toBe(["Registered {$post} {$old} in {$provider}"])
        // The run asked for more: the model's own line says that the guess was not read.
        ->and($lines[0])->toBe('Kept app/Policies/News/PostPolicy.php nothing to add; the host\'s policy guess could not be read')
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorOldCall($post, $old))
        ->and(file_exists($tree->path('app/Policies/Blog/PostPolicy.php')))->toBeFalse();
});

it('adds the old file\'s missing methods in place in the run that registers it', function (): void {
    [$tree, $media, $old, $file, $keys] = finProtectorOldHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $source = (string) file_get_contents($file);
    $update = finProtectorOldUpdate($keys['update']);

    $plan = finProtectorPlanFor($tree, $media);

    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->policy)->toBe($old)
        ->and($plan->file)->toBe($file)
        // Written as a fresh run writes it, under the names the file has for the two classes.
        ->and($plan->add)->toBe(['update' => $update])
        ->and($plan->result)->toBe(finProtectorOldWith($source, $update))
        ->and($plan->notes)->toBe([])
        ->and($plan->warnings)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and(class_exists($old, false))->toBeFalse();

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$old, $file]]));

    $before = $tree->hash();

    // A dry run names what the real run then writes, and writes nothing.
    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Would add', 'Would register', 'Would list', 'Would create', 'Looks moved', 'Skipped'))->toBe([
            'Would add app/Policies/MediaPolicy.php update',
            "Would register {$media} {$old} in {$provider}",
            "Would list {$provider} bootstrap/providers.php",
        ])
        ->and($tree->hash())->toBe($before);

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Added', 'Registered', 'Listed', 'Created', 'Looks moved', 'Skipped'))->toBe([
            'Added app/Policies/MediaPolicy.php update',
            "Registered {$media} {$old} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
        ])
        ->and((string) end($lines))->not->toContain(' to look at.')
        // Every method that was there is byte for byte as it was.
        ->and(file_get_contents($file))->toBe(finProtectorOldWith($source, $update))
        ->and(finProtectorLint((string) file_get_contents($file)))->toBe('ok')
        ->and(file_exists($tree->path('app/Policies/Vendor')))->toBeFalse()
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorOldCall($media, $old));
});

it('takes Laravel\'s trait as read: its four names count as methods the class has', function (): void {
    [$tree, $media, $old, $file, $keys] = finProtectorOldHost(['viewAny', 'view'], ['viewAny', 'view'], ['allow', 'deny', 'denyWithStatus', 'denyAsNotFound', 'publish']);

    $plan = finProtectorPlanFor($tree, $media);

    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->file)->toBe($file)
        // publish is added. The four others are the trait's: none gets a second method of its name.
        ->and(array_keys($plan->add))->toBe(['publish'])
        ->and($plan->notes)->toBe([
            'allow is not public, so Laravel cannot call it',
            'deny is not public, so Laravel cannot call it',
            "denyWithStatus does not name {$keys['denyWithStatus']}",
            "denyAsNotFound does not name {$keys['denyAsNotFound']}",
        ])
        ->and($plan->refused)->toBe([])
        ->and(finProtectorLint((string) $plan->result))->toBe('ok')
        ->and(class_exists($old, false))->toBeFalse();

    foreach (['allow', 'deny', 'denyWithStatus', 'denyAsNotFound'] as $name) {
        expect($plan->result)->not->toContain("function {$name}(");
    }

    // Registered and loaded, the class answers for itself, and says the same of the four.
    Gate::policy($media, $old);

    finProtectorNewProcess($tree);

    $loaded = finProtectorPlanFor($tree, $media);

    expect(class_exists($old, false))->toBeTrue()
        ->and($loaded->action)->toBe(PlanAction::Add)
        ->and(array_keys($loaded->add))->toBe(['publish'])
        ->and($loaded->notes)->toBe($plan->notes)
        ->and($loaded->result)->toBe($plan->result);
});

it('finds the file that takes the model behind one that does not', function (): void {
    [$tree, $media, $old, $file, $keys] = finProtectorOldHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $source = (string) file_get_contents($file);
    $update = finProtectorOldUpdate($keys['update']);

    // The first file in path order is typed for a model that moved away.
    $first = $tree->policy('Policies\\Legacy\\MediaPolicy', finProtectorOldCode($tree->root.'Policies\\Legacy\\MediaPolicy', 'App\\Models\\Media', ['view' => 'View:Media']));
    $firstSource = (string) file_get_contents($first);

    expect(app(PolicyOwner::class)->leftBehindAll($media, app(PolicyTargets::class)->for($media)))->toBe([$first, $file]);

    $plan = finProtectorPlanFor($tree, $media);

    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->policy)->toBe($old)
        ->and($plan->file)->toBe($file)
        ->and($plan->warnings)->toBe([]);

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$old, $file]]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Added', 'Registered', 'Created', 'Looks moved'))->toBe([
            'Added app/Policies/MediaPolicy.php update',
            "Registered {$media} {$old} in {$provider}",
        ])
        ->and(file_get_contents($file))->toBe(finProtectorOldWith($source, $update))
        ->and(file_get_contents($first))->toBe($firstSource)
        ->and(file_exists($tree->path('app/Policies/Vendor')))->toBeFalse();
});

it('gives an old file to the model it is typed for where two models share a short name', function (): void {
    $tree = HostTree::make();
    $blog = $tree->model('Models\\Blog\\Post');
    $news = $tree->model('Models\\News\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($blog, only: ['viewAny', 'view']));

    $tree->resource($news, only: ['viewAny', 'view']);

    // One old file of that name, in a folder no naming rule reaches, typed for the first model.
    $old = $tree->root.'Policies\\Legacy\\PostPolicy';
    $file = $tree->policy('Policies\\Legacy\\PostPolicy', finProtectorOldCode($old, $blog, $keys));

    $plans = finProtectorPlans($tree);

    expect(finProtectorActions($plans))->toBe([$blog => PlanAction::Keep, $news => PlanAction::Create])
        ->and($plans[0]->policy)->toBe($old)
        ->and($plans[0]->file)->toBe($file)
        ->and($plans[0]->warnings)->toBe([])
        // For the other model the file takes another: warn, then write.
        ->and($plans[1]->file)->toBe($tree->path('app/Policies/News/PostPolicy.php'))
        ->and($plans[1]->warnings)->toBe(['app/Policies/Legacy/PostPolicy.php looks like this model\'s policy from before a move']);
});

it('treats the old file as the model\'s own policy for a forced model: its methods are replaced in place', function (): void {
    [$tree, $media, $old, $file] = finProtectorOldHost(['viewAny', 'view'], ['viewAny', 'view'], ['deny']);

    // The earlier generator spelled its keys its own way.
    file_put_contents($file, finProtectorOldCode($old, $media, ['viewAny' => 'ViewAny:Media', 'view' => 'View:Media']));

    $before = $tree->hash();
    $plans = app(PolicyPlanner::class)->plan(null, [$media]);

    expect($tree->hash())->toBe($before)
        ->and($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Replace)
        ->and($plans[0]->policy)->toBe($old)
        ->and($plans[0]->file)->toBe($file)
        ->and(array_keys($plans[0]->replace))->toBe(['viewAny', 'view'])
        ->and($plans[0]->add)->toBe([])
        // deny is the trait's: it is there, it is not the file's own, and it is not replaced.
        ->and($plans[0]->notes)->toBe(['deny is not public, so Laravel cannot call it', 'deny is inherited and not replaced'])
        ->and($plans[0]->warnings)->toBe([])
        ->and($plans[0]->notInForce)->toBe("not in force: Laravel gives no policy for {$media}")
        ->and(finProtectorLint((string) $plans[0]->result))->toBe('ok')
        ->and(class_exists($old, false))->toBeFalse();
});

it('registers an old file that takes a model whose resource declares no ability', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $resource = $tree->root.'Filament\\Resources\\MediaResource';

    // A resource whose attribute takes every default ability away and adds none.
    $tree->policy($resource, "<?php\n\nnamespace {$tree->root}Filament\\Resources;\n\n"
        ."use Filament\\Resources\\Resource;\nuse FinityLabs\\FinProtector\\Attributes\\Permissions;\n\n"
        ."#[Permissions(except: ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])]\n"
        ."class MediaResource extends Resource\n{\n    protected static ?string \$model = \\{$media}::class;\n}\n");

    Filament::getPanel('desk')->resources([$resource]);
    app(PermissionRegistry::class)->forget();

    // The old policy has its methods all the same.
    $old = $tree->root.'Policies\\MediaPolicy';
    $file = $tree->policy('Policies\\MediaPolicy', finProtectorOldCode($old, $media, ['viewAny' => 'ViewAny:Media', 'view' => 'View:Media']));

    $plans = finProtectorPlans($tree);

    // The file's rules decide again, whatever the resource declares today.
    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Keep)
        ->and($plans[0]->policy)->toBe($old)
        ->and($plans[0]->file)->toBe($file)
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->warnings)->toBe([])
        ->and(app(RegistrationPlanner::class)->plan($plans)->of($media)?->policy)->toBe($old);
});

// ---- the role model -------------------------------------------------------------------------------------------------

it('registers an old policy of the role model like any other where registerRolePolicy() is off', function (): void {
    $tree = HostTree::make();

    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy(false));

    app(PermissionRegistry::class)->forget();

    $role = app(PermissionRegistrar::class)->getRoleClass();
    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    // The role policy of an earlier generator, with one method, under that generator's own key.
    $old = $tree->root.'Policies\\RolePolicy';
    $file = $tree->policy('Policies\\RolePolicy', finProtectorOldCode($old, $role, ['view' => 'View:Role']));
    $source = (string) file_get_contents($file);

    $plan = finProtectorPlanFor($tree, $role);

    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->policy)->toBe($old)
        ->and($plan->file)->toBe($file)
        ->and($plan->warnings)->toBe([])
        ->and($plan->add)->not->toBe([])->not->toHaveKey('view')
        ->and(class_exists($old, false))->toBeFalse();

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$role => [$old, $file]]));

    [$exit, $lines] = finProtectorGenerate();

    $after = (string) file_get_contents($file);

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Registered', 'Listed', 'Created', 'Looks moved', 'Skipped'))->toBe([
            "Registered {$role} {$old} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
        ])
        // What was there stays, byte for byte, with the new methods before the closing brace. The import of the model and of the user are there already.
        ->and($after)->toStartWith(substr($source, 0, -3))->toBe($plan->result)
        ->and(substr_count($after, 'public function view('))->toBe(1)
        ->and(finProtectorLint($after))->toBe('ok')
        ->and(file_exists($tree->path('app/Policies/Vendor')))->toBeFalse()
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorOldCall($role, $old));
});

it('leaves an old policy of the role model alone where the shipped role policy decides', function (): void {
    $tree = HostTree::make();

    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy(true));

    app(PermissionRegistry::class)->forget();

    $role = app(PermissionRegistrar::class)->getRoleClass();
    $old = $tree->root.'Policies\\RolePolicy';

    $tree->policy('Policies\\RolePolicy', finProtectorOldCode($old, $role, ['view' => 'View:Role']));

    finProtectorRowsInPlace();
    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($role).finProtectorStateDone());

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate();

    // The shipped policy is the role model's: the old file is neither registered nor added to, and no fresh one is written.
    expect($exit)->toBe(0)
        ->and($lines[0])->toBe("Skipped {$role} the shipped role policy decides (registerRolePolicy)")
        ->and(finProtectorOldLines($lines, 'Registered', 'Listed', 'Created', 'Added', 'Looks moved'))->toBe([])
        ->and($tree->hash())->toBe($before)
        ->and(class_exists($old, false))->toBeFalse();

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);
});

// ---- the refusal, and the next run ----------------------------------------------------------------------------------

it('registers an old file it refuses to add to, adds nothing and exits 1', function (string $case): void {
    [$tree, $media, $old, $file] = finProtectorOldRefusedHost($case);

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $source = (string) file_get_contents($file);
    $refusal = "{$old} is not in force and extends a class or uses a trait, so what it inherits cannot be read: nothing is added";

    $plan = finProtectorPlanFor($tree, $media);

    // The refusal is about the add alone: the plan keeps the old class and the old file, so the run registers them.
    expect($plan->action)->toBe(PlanAction::Skip)
        ->and($plan->policy)->toBe($old)
        ->and($plan->file)->toBe($file)
        ->and($plan->refused)->toBe([$refusal])
        ->and($plan->add)->toBe([])
        ->and($plan->result)->toBeNull()
        ->and($plan->warnings)->toBe([])
        ->and(class_exists($old, false))->toBeFalse();

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$old, $file]]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        // The model's own line ends with the refusal: the run registers the policy, so it does not also say that it is not in force.
        ->and(finProtectorOldLines($lines, 'Skipped', 'Registered', 'Listed', 'Created', 'Added', 'Looks moved'))->toBe([
            "Skipped {$media} {$refusal}",
            "Registered {$media} {$old} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
        ])
        ->and(file_get_contents($file))->toBe($source)
        ->and(file_exists($tree->path('app/Policies/Vendor')))->toBeFalse()
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorOldCall($media, $old))
        ->and(finProtectorOldListed($tree))->toBeTrue();
})->with([
    'another trait',
    'another trait that is named as Laravel\'s is',
    'Laravel\'s trait and one more',
    'a parent class',
]);

it('adds on the next run to the old file the run before registered and refused', function (string $case): void {
    [$tree, $media, $old, $file, $keys] = finProtectorOldRefusedHost($case);

    $source = (string) file_get_contents($file);
    $update = finProtectorOldUpdate($keys['update']);

    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$old, $file]]));

    expect(finProtectorGenerate()[0])->toBe(1)
        ->and(file_get_contents($file))->toBe($source);

    // The next process: the provider's call is made, and Laravel loads the old class with what it extends or uses.
    finProtectorOldNextProcess($tree);

    expect(Gate::getPolicyFor($media)::class)->toBe($old);

    $plan = finProtectorPlanFor($tree, $media);

    // The class can be read whole now. delete is what it uses or extends: it is there, and is not written a second time.
    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->policy)->toBe($old)
        ->and($plan->file)->toBe($file)
        ->and($plan->add)->toBe(['update' => $update])
        ->and($plan->notes)->toBe([])
        ->and($plan->refused)->toBe([])
        ->and($plan->notInForce)->toBeNull();

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Added', 'Skipped', 'Registered', 'Listed', 'Created'))->toBe(['Added app/Policies/MediaPolicy.php update'])
        ->and((string) end($lines))->not->toContain(' to look at.')
        ->and(file_get_contents($file))->toBe(finProtectorOldWith($source, $update))
        ->and(finProtectorLint((string) file_get_contents($file)))->toBe('ok');
})->with([
    'another trait',
    'another trait that is named as Laravel\'s is',
    'Laravel\'s trait and one more',
    'a parent class',
]);

it('adds to a policy at the model\'s own place that is written and not in force where it uses only Laravel\'s trait', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($media, only: ['viewAny', 'view', 'update']));

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $class = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';
    $source = finProtectorOldCode($class, $media, array_diff_key($keys, ['update' => true]));
    $file = $tree->policy($class, $source);
    $update = finProtectorOldUpdate($keys['update']);

    $plan = finProtectorPlanFor($tree, $media);

    expect($plan->action)->toBe(PlanAction::Add)
        ->and($plan->policy)->toBe($class)
        ->and($plan->file)->toBe($file)
        ->and($plan->add)->toBe(['update' => $update])
        ->and($plan->refused)->toBe([])
        ->and($plan->notInForce)->toBe("not in force: Laravel gives no policy for {$media}")
        ->and(class_exists($class, false))->toBeFalse();

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$class, $file]]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Added', 'Skipped', 'Registered'))->toBe([
            'Added app/Policies/Vendor/Media/MediaPolicy.php update',
            "Registered {$media} {$class} in {$provider}",
        ])
        ->and(file_get_contents($file))->toBe(finProtectorOldWith($source, $update));
});

it('registers a policy at the model\'s own place that it refuses to add to, and adds on the next run', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($media, only: ['viewAny', 'view', 'update']));

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $class = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';
    $base = finProtectorOldBase($tree, $media, []);

    // The generator's own text for viewAny and view, made to extend a class of the tree.
    $source = str_replace("class MediaPolicy\n", "class MediaPolicy extends \\{$base}\n", app(PolicyText::class)->newFile($class, $media, BaseUser::class, array_diff_key($keys, ['update' => true])));
    $file = $tree->policy($class, $source);
    $refusal = "{$class} is not in force and extends a class or uses a trait, so what it inherits cannot be read: nothing is added";

    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$class, $file]]));

    [$exit, $lines] = finProtectorGenerate();

    expect($source)->toContain("extends \\{$base}")
        ->and($exit)->toBe(1)
        ->and(finProtectorOldLines($lines, 'Skipped', 'Registered', 'Listed', 'Added'))->toBe([
            "Skipped {$media} {$refusal}",
            "Registered {$media} {$class} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
        ])
        ->and(file_get_contents($file))->toBe($source);

    finProtectorOldNextProcess($tree);

    expect(Gate::getPolicyFor($media)::class)->toBe($class);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Skipped', 'Registered', 'Listed', 'Added'))->toBe(['Added app/Policies/Vendor/Media/MediaPolicy.php update'])
        ->and(file_get_contents($file))->toBe(finProtectorOldWith($source, finProtectorOldUpdate($keys['update'])));
});

// ---- warn, then write -----------------------------------------------------------------------------------------------

/**
 * An old file whose methods do not say that it is the model's policy: the
 * run warns, writes a fresh policy at the target and registers that one.
 * The old file is untouched and not registered.
 */
function finProtectorOldWarnsThenWrites(string $case): void
{
    [$tree, $media, $old, $file, $keys] = finProtectorOldHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $target = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';

    $source = match ($case) {
        'take another model' => finProtectorOldCode($old, 'App\\Models\\Media', ['viewAny' => 'ViewAny:Media', 'view' => 'View:Media']),
        'take two models' => str_replace('update(AuthUser $authUser, Media $record)', 'update(AuthUser $authUser, \\App\\Models\\Post $record)', finProtectorOldCode($old, $media, $keys)),
        'tell nothing' => finProtectorOldCode($old, $media, ['viewAny' => $keys['viewAny']]),
    };

    file_put_contents($file, $source);

    $warning = 'app/Policies/MediaPolicy.php looks like this model\'s policy from before a move';
    $plan = finProtectorPlanFor($tree, $media);

    expect($plan->action)->toBe(PlanAction::Create)
        ->and($plan->policy)->toBe($target)
        ->and($plan->file)->toBe($tree->path('app/Policies/Vendor/Media/MediaPolicy.php'))
        ->and($plan->warnings)->toBe([$warning]);

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$target, $tree->path('app/Policies/Vendor/Media/MediaPolicy.php')]]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Looks moved', 'Created', 'Registered', 'Added'))->toBe([
            "Looks moved {$media} {$warning}",
            'Created app/Policies/Vendor/Media/MediaPolicy.php 3 methods; a policy that only a panel registers is not seen from the console',
            "Registered {$media} {$target} in {$provider}",
        ])
        // The old file is untouched and not registered.
        ->and(file_get_contents($file))->toBe($source)
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorOldCall($media, $target))->not->toContain("\\{$old}::class");
}

it('warns, then writes, where the old file\'s methods take another model', function (): void {
    finProtectorOldWarnsThenWrites('take another model');
});

it('warns, then writes, where the old file\'s methods take two models', function (): void {
    finProtectorOldWarnsThenWrites('take two models');
});

it('warns, then writes, where the old file\'s methods tell nothing', function (): void {
    finProtectorOldWarnsThenWrites('tell nothing');
});

it('warns, then writes, where the old file\'s class is not named as its file is', function (): void {
    [$tree, $media, $old, $file, $keys] = finProtectorOldHost();

    // PHP finds a class by its file's name: this one could never be loaded for the model.
    $source = str_replace('class MediaPolicy', 'class FormerMediaPolicy', (string) file_get_contents($file));

    file_put_contents($file, $source);

    $owner = app(PolicyOwner::class);

    // Its methods take the model all the same.
    expect($owner->takes($file, $tree->root.'Policies\\FormerMediaPolicy', $media))->toBe('takes')
        ->and($owner->leftBehindAll($media, app(PolicyTargets::class)->for($media)))->toBe([$file])
        ->and($owner->classLeftIn($file, $media))->toBeNull();

    $plan = finProtectorPlanFor($tree, $media);

    expect($plan->action)->toBe(PlanAction::Create)
        ->and($plan->policy)->toBe($tree->root.'Policies\\Vendor\\Media\\MediaPolicy')
        ->and($plan->warnings)->toBe(['app/Policies/MediaPolicy.php looks like this model\'s policy from before a move'])
        ->and(file_get_contents($file))->toBe($source);
});

it('warns, naming each, and writes a fresh policy where two files take the model', function (): void {
    [$tree, $media, $old, $file, $keys] = finProtectorOldHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $target = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';
    $second = $tree->root.'Policies\\Legacy\\MediaPolicy';
    $secondFile = $tree->policy('Policies\\Legacy\\MediaPolicy', finProtectorOldCode($second, $media, $keys));
    $sources = [(string) file_get_contents($file), (string) file_get_contents($secondFile)];

    $warning = 'app/Policies/Legacy/MediaPolicy.php, app/Policies/MediaPolicy.php each take this model, so none is registered: register the one you want with Gate::policy()';
    $plan = finProtectorPlanFor($tree, $media);

    // The run cannot tell whose policy the model's is: none of the two is registered, and a fresh one is planned.
    expect($plan->action)->toBe(PlanAction::Create)
        ->and($plan->policy)->toBe($target)
        ->and($plan->warnings)->toBe([$warning]);

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$target, $tree->path('app/Policies/Vendor/Media/MediaPolicy.php')]]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Looks moved', 'Created', 'Registered', 'Added', 'Skipped'))->toBe([
            "Looks moved {$media} {$warning}",
            'Created app/Policies/Vendor/Media/MediaPolicy.php 3 methods; a policy that only a panel registers is not seen from the console',
            "Registered {$media} {$target} in {$provider}",
        ])
        ->and(is_file($tree->path('app/Policies/Vendor/Media/MediaPolicy.php')))->toBeTrue()
        ->and([(string) file_get_contents($file), (string) file_get_contents($secondFile)])->toBe($sources)
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorOldCall($media, $target))->not->toContain("\\{$old}::class")->not->toContain("\\{$second}::class");
});

// ---- a file at the target wins --------------------------------------------------------------------------------------

it('registers the policy at the target and leaves an old file beside it alone', function (int $oldFiles): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $keys = finProtectorKeysOf($tree, $tree->resource($media, only: ['viewAny', 'view']));

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $target = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';

    // The state a run leaves that warned and then wrote: the fresh policy at the target, written and not in force, and the old files that take the model.
    $written = $tree->policy($target, app(PolicyText::class)->newFile($target, $media, BaseUser::class, $keys));
    $old = [];

    foreach (array_slice(['Policies\\MediaPolicy', 'Policies\\Legacy\\MediaPolicy'], 0, $oldFiles) as $name) {
        $old[$tree->root.$name] = $tree->policy($name, finProtectorOldCode($tree->root.$name, $media, $keys));
    }

    $sources = array_map(static fn (string $path): string => (string) file_get_contents($path), [$written, ...array_values($old)]);
    $plan = finProtectorPlanFor($tree, $media);

    expect($plan->action)->toBe(PlanAction::Keep)
        ->and($plan->policy)->toBe($target)
        ->and($plan->file)->toBe($written)
        ->and($plan->warnings)->toBe([]);

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$target, $written]]));

    [$exit, $lines] = finProtectorGenerate();

    $registered = (string) file_get_contents($tree->path($provider));

    expect($exit)->toBe(0)
        // The call names the target's class.
        ->and(finProtectorOldLines($lines, 'Registered', 'Looks moved', 'Created', 'Added', 'Skipped'))->toBe(["Registered {$media} {$target} in {$provider}"])
        ->and(implode("\n", $lines))->not->toContain('each take this model')
        ->and(array_map(static fn (string $path): string => (string) file_get_contents($path), [$written, ...array_values($old)]))->toBe($sources)
        ->and($registered)->toContain(finProtectorOldCall($media, $target));

    foreach (array_keys($old) as $class) {
        expect($registered)->not->toContain("\\{$class}::class");
    }
})->with([
    'one old file that takes the model' => [1],
    'two old files that take the model' => [2],
]);

// ---- once it is registered ------------------------------------------------------------------------------------------

it('treats a registered old file as the model\'s own policy on the next run', function (): void {
    [$tree, $media, $old, $file, $keys] = finProtectorOldHost();

    // What the provider's call does at boot.
    Gate::policy($media, $old);

    $plans = finProtectorPlans($tree);

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->action)->toBe(PlanAction::Add)
        ->and($plans[0]->policy)->toBe($old)
        ->and($plans[0]->file)->toBe($file)
        ->and($plans[0]->gave)->toBe($old)
        ->and($plans[0]->add)->toBe(['update' => finProtectorOldUpdate($keys['update'])])
        // A policy registered for the model alone is the model's own wherever its file is: nothing is said about where it would sit.
        ->and($plans[0]->notes)->toBe([])
        ->and($plans[0]->warnings)->toBe([])
        ->and($plans[0]->notInForce)->toBeNull()
        // And no line is planned: Laravel gives the policy.
        ->and(app(RegistrationPlanner::class)->plan($plans)->registrations)->toBe([]);
});

it('rewrites nothing in a registered old file without --force', function (): void {
    [$tree, $media, $old, $file, $keys] = finProtectorOldHost(['viewAny', 'view'], ['viewAny', 'view']);

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    // The earlier generator spelled its keys its own way: both methods are there, and neither names the key the registry has.
    $source = finProtectorOldCode($old, $media, ['viewAny' => 'ViewAny:Media', 'view' => 'View:Media']);

    file_put_contents($file, $source);

    $said = "viewAny does not name {$keys['viewAny']}; view does not name {$keys['view']}";

    finProtectorRowsInPlace();
    finProtectorFreshProcess(finProtectorOldInForce([$media => [$old, $file]]));

    // The run that registers it.
    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Kept', 'Added', 'Replaced', 'Created', 'Registered'))->toBe([
            "Kept app/Policies/MediaPolicy.php {$said}",
            "Registered {$media} {$old} in {$provider}",
        ])
        ->and(file_get_contents($file))->toBe($source);

    // A later run: registered, in force, loaded.
    finProtectorOldNextProcess($tree);

    expect(Gate::getPolicyFor($media)::class)->toBe($old);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Kept', 'Added', 'Replaced', 'Created', 'Registered'))->toBe(["Kept app/Policies/MediaPolicy.php {$said}"])
        ->and(file_get_contents($file))->toBe($source);
});

// ---- policies that are in force -------------------------------------------------------------------------------------

it('plans no write and no line where every model an earlier generator left a policy for has a policy in force', function (): void {
    $tree = HostTree::make();
    $root = $tree->root;
    $mail = "Acme{$tree->id}\\Mail\\";

    $template = $tree->packageModel('acme/mail', $mail, 'Models\\Template');
    $message = $tree->packageModel('acme/mail', $mail, 'Models\\Message');
    $recipient = $tree->packageModel('acme/mail', $mail, 'Models\\Recipient');
    $badge = $tree->packageModel('acme/badges', "Acme{$tree->id}\\Badges\\", 'Models\\Badge');
    $activity = $tree->packageModel('acme/log', "Acme{$tree->id}\\Log\\", 'Models\\Activity');

    // The host's own guess: the policy of a model of the mail package sits in a subfolder of app/Policies.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => str_starts_with($class, $mail)
        ? $root.'Policies\\Mail\\'.class_basename($class).'Policy'
        : str_replace('\\Models\\', '\\Policies\\', $class).'Policy');

    $keys = [];

    foreach ([$template, $message, $recipient, $badge, $activity] as $model) {
        $keys[$model] = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view', 'update']));
    }

    // Five policies of an earlier generator, each complete.
    $five = [
        $template => 'Policies\\Mail\\TemplatePolicy',
        $message => 'Policies\\Mail\\MessagePolicy',
        $recipient => 'Policies\\Mail\\RecipientPolicy',
        $badge => 'Policies\\BadgePolicy',
        $activity => 'Policies\\ActivityPolicy',
    ];

    $files = [];

    foreach ($five as $model => $name) {
        $files[] = $tree->policy($name, finProtectorOldCode($root.$name, $model, $keys[$model]));
    }

    // Three are in force through the guess. The fourth is in force by a call in a provider of the host.
    Gate::policy($badge, $root.'Policies\\BadgePolicy');

    // The fifth is not: the model's own package registers a policy of its own for it.
    $own = "Acme{$tree->id}\\Log\\Policies\\ActivityPolicy";

    $tree->file('vendor/acme/log/src/Policies/ActivityPolicy.php', finProtectorOldCode($own, $activity, $keys[$activity], []));

    Gate::policy($activity, $own);

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();

    Process::fake(['*' => static fn () => Process::result('')]);

    $list = (string) file_get_contents($tree->path('bootstrap/providers.php'));
    $hashes = array_map(static fn (string $path): string => (string) hash_file('sha256', $path), $files);
    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(finProtectorOldLines($lines, 'Created', 'Added', 'Replaced', 'Registered', 'Listed', 'Looks moved'))->toBe([])
        ->and(array_map(static fn (string $path): string => (string) hash_file('sha256', $path), $files))->toBe($hashes)
        ->and(file_exists($tree->path('app/Providers/ProtectorPolicyServiceProvider.php')))->toBeFalse()
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe($list)
        ->and($tree->hash())->toBe($before)
        // The four decide. The fifth is as found and not in force: Laravel gives the package's own policy.
        ->and(Gate::getPolicyFor($template)::class)->toBe($root.'Policies\\Mail\\TemplatePolicy')
        ->and(Gate::getPolicyFor($message)::class)->toBe($root.'Policies\\Mail\\MessagePolicy')
        ->and(Gate::getPolicyFor($recipient)::class)->toBe($root.'Policies\\Mail\\RecipientPolicy')
        ->and(Gate::getPolicyFor($badge)::class)->toBe($root.'Policies\\BadgePolicy')
        ->and(Gate::getPolicyFor($activity)::class)->toBe($own)
        ->and(class_exists($root.'Policies\\ActivityPolicy', false))->toBeFalse();

    Process::assertNothingRan();
});

<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

/**
 * What the provider the generator writes holds, as findings of the check: a
 * call whose policy is gone, a call another registration outranks, and a
 * policy that is written and not in force, with what brings it into force.
 */
const FIN_PROTECTOR_PROVIDER = 'app/Providers/ProtectorPolicyServiceProvider.php';

/**
 * The errors and warnings the real plans give, with no row plan.
 *
 * @return list<CheckFinding>
 */
function finProtectorCallFound(): array
{
    $plans = app(PolicyPlanner::class)->plan();

    return app(Checker::class)->found($plans, app(RegistrationPlanner::class)->plan($plans), []);
}

/**
 * The findings of the whole check that are of one type.
 *
 * @return list<CheckFinding>
 */
function finProtectorCallResult(CheckType $type): array
{
    return array_values(array_filter(app(Checker::class)->result()->findings, static fn (CheckFinding $finding): bool => $finding->type === $type));
}

/**
 * The type and the subject of each finding.
 *
 * @param  list<CheckFinding>  $found
 *
 * @return list<array{0: string, 1: string}>
 */
function finProtectorCallList(array $found): array
{
    return array_map(static fn (CheckFinding $finding): array => [$finding->type->value, $finding->subject], $found);
}

/**
 * The provider with a call for each model given, and what stands before the
 * calls in boot(). Listed and loaded, unless it is said to be neither.
 *
 * @param  array<string, string>  $calls  model => policy
 */
function finProtectorCallProvider(HostTree $tree, array $calls, bool $loaded = true, string $before = ''): void
{
    $body = $before;

    foreach ($calls as $model => $policy) {
        $body .= "        Gate::policy(\n            \\{$model}::class,\n            \\{$policy}::class,\n        );\n";
    }

    $tree->provider("<?php\n\nnamespace {$tree->root}Providers;\n\nuse Illuminate\\Support\\Facades\\Gate;\nuse Illuminate\\Support\\ServiceProvider;\n\n"
        ."class ProtectorPolicyServiceProvider extends ServiceProvider\n{\n    public function boot(): void\n    {\n{$body}    }\n}\n");

    if ($loaded) {
        $tree->loadedProvider();
    }
}

/**
 * A tree with one package's model that declares one ability. Returns the
 * tree, the model and the policy the generator writes for it.
 *
 * @return array{0: HostTree, 1: string, 2: string}
 */
function finProtectorCallMedia(): array
{
    $tree = HostTree::make();
    $model = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $tree->resource($model, only: ['viewAny']);

    return [$tree, $model, $tree->root.'Policies\\Vendor\\Media\\MediaPolicy'];
}

/**
 * The generated policy of that model, on disk under the class given.
 */
function finProtectorCallWritten(HostTree $tree, string $model, string $policy): void
{
    $keys = finProtectorKeysOf($tree, (string) array_key_last((array) config('fin-protector.overrides')));

    $tree->policy($policy, app(PolicyText::class)->newFile($policy, $model, BaseUser::class, $keys));
}

it('names the provider of a call whose policy class is gone, once for the model', function (): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    finProtectorCallProvider($tree, [$model => $policy]);
    Gate::policy($model, $policy);

    $found = finProtectorCallFound();

    expect(finProtectorCallList($found))->toBe([['policy-class-gone', $model]])
        ->and($found[0]->level())->toBe(CheckLevel::Error)
        ->and($found[0]->text)->toBe(FIN_PROTECTOR_PROVIDER." registers {$policy} for it, and that class does not exist")
        ->and($found[0]->file)->toBe(FIN_PROTECTOR_PROVIDER)
        ->and($found[0]->wayOut)->toBe('take the line out of '.FIN_PROTECTOR_PROVIDER.', then run php artisan fin-protector:generate Media');
});

it('names the call to take out where a gone class is registered by no provider of the generator\'s', function (): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    Gate::policy($model, $policy);

    $found = finProtectorCallFound();

    expect(finProtectorCallList($found))->toBe([['policy-class-gone', $model]])
        ->and($found[0]->text)->toBe("Laravel has a policy class for it that does not exist (Target class [{$policy}] does not exist)")
        ->and($found[0]->file)->toBeNull()
        ->and($found[0]->wayOut)->toBe('take out the Gate::policy() call that names the class, or restore the class');
});

it('ends the way out after the file where the gone class is the role model\'s: the shipped policy decides once the line is out', function (): void {
    $tree = HostTree::make();
    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy());
    FinProtector::forget();
    $role = app(PermissionRegistrar::class)->getRoleClass();
    $policy = $tree->root.'Policies\\RolePolicy';
    finProtectorCallProvider($tree, [$role => $policy]);
    Gate::policy($role, $policy);

    $found = finProtectorCallFound();

    expect(finProtectorCallList($found))->toBe([['policy-class-gone', $role]])
        ->and($found[0]->wayOut)->toBe('take the line out of '.FIN_PROTECTOR_PROVIDER);
});

it('warns of a call another registration outranks, and notes the file it names as unused', function (): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    $other = $tree->root.'Policies\\Listening\\MediaPolicy';
    finProtectorCallWritten($tree, $model, $policy);
    finProtectorCallWritten($tree, $model, $other);
    finProtectorCallProvider($tree, [$model => $policy]);
    Gate::policy($model, $other);
    finProtectorNewProcess($tree);

    $found = finProtectorCallFound();

    expect(finProtectorCallList($found))->toBe([['call-outranked', $model]])
        ->and($found[0]->level())->toBe(CheckLevel::Warning)
        ->and($found[0]->text)->toBe(FIN_PROTECTOR_PROVIDER." registers {$policy} for it and Laravel gives {$other}, so the line does nothing")
        ->and($found[0]->wayOut)->toBe('take the line out of '.FIN_PROTECTOR_PROVIDER)
        ->and($found[0]->file)->toBe(FIN_PROTECTOR_PROVIDER)
        ->and(array_column(finProtectorCallResult(CheckType::UnusedPolicyFile), 'subject'))->toBe(['app/Policies/Vendor/Media/MediaPolicy.php']);
});

it('finds a written policy that is not in force once: no unused file and no outranked call beside it', function (bool $withCall): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    finProtectorCallWritten($tree, $model, $policy);

    if ($withCall) {
        finProtectorCallProvider($tree, [$model => $policy], loaded: false);
    }

    finProtectorNewProcess($tree);

    $found = finProtectorCallFound();

    expect(finProtectorCallList($found))->toBe([['policy-not-in-force', $model]])
        ->and($found[0]->level())->toBe(CheckLevel::Error)
        ->and($found[0]->text)->toBe("app/Policies/Vendor/Media/MediaPolicy.php holds its policy {$policy}, which is not in force: Laravel gives no policy for the model")
        ->and($found[0]->file)->toBe('app/Policies/Vendor/Media/MediaPolicy.php')
        ->and($found[0]->wayOut)->toBe('php artisan fin-protector:generate')
        ->and(finProtectorCallResult(CheckType::UnusedPolicyFile))->toBe([]);
})->with(['with no call' => [false], 'with its call in a provider that is not loaded' => [true]]);

it('leaves an outranked call to the policy that is not in force: the namesake\'s registration is named there', function (): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    $flat = $tree->model('Models\\Media');
    $other = $tree->root.'Policies\\MediaPolicy';
    finProtectorCallWritten($tree, $model, $policy);
    $tree->policy($other, finProtectorPolicyCode($other, finProtectorMethods(['viewAny' => 'media.viewAny']), [BaseUser::class.' as User']));
    finProtectorCallProvider($tree, [$model => $policy]);

    // The host gives the policy of its own model to the package's.
    Gate::policy($flat, $other);
    Gate::policy($model, $other);
    finProtectorNewProcess($tree);

    $types = array_column(finProtectorCallList(finProtectorCallFound()), 0);

    // Registered for two models it is a shared policy, and in force: the call does nothing.
    expect($types)->toContain('call-outranked')->not->toContain('policy-not-in-force');

    // The same call beside a plan that says the written policy is not in force.
    $plans = array_map(static fn ($plan) => $plan->with(notInForce: 'not in force', policy: $policy), app(PolicyPlanner::class)->plan());
    $found = app(Checker::class)->found($plans, app(RegistrationPlanner::class)->plan($plans), []);

    expect(array_column(finProtectorCallList($found), 0))->toContain('policy-not-in-force')->not->toContain('call-outranked');
});

it('names the methods of a policy that is not in force by that policy, with the class that answers in its place on the model\'s line', function (): void {
    $tree = HostTree::make();
    $flat = $tree->model('Models\\Post');
    $nested = $tree->model('Models\\Blog\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($nested, only: ['viewAny', 'view']));
    $root = $tree->root;
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $root.'Policies\\'.class_basename($class).'Policy');
    $user = [BaseUser::class.' as User'];
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => 'flat.viewAny']), $user));
    $tree->policy('Policies\\Blog\\PostPolicy', finProtectorPolicyCode($root.'Policies\\Blog\\PostPolicy', finProtectorMethods(['viewAny' => $keys['viewAny']]), $user));
    finProtectorNewProcess($tree);

    $found = finProtectorCallFound();
    $byType = array_column($found, null, 'subject');

    expect($flat)->not->toBe($nested)
        ->and(finProtectorCallList($found))->toEqualCanonicalizing([['policy-not-in-force', $nested], ['no-method', $keys['view']]])
        ->and($byType[$nested]->text)->toBe("app/Policies/Blog/PostPolicy.php holds its policy {$root}Policies\\Blog\\PostPolicy, which is not in force: Laravel gives {$root}Policies\\PostPolicy for the model")
        ->and($byType[$nested]->wayOut)->toBe('register it with Gate::policy() in a provider\'s boot()')
        ->and($byType[$keys['view']]->text)->toStartWith("{$root}Policies\\Blog\\PostPolicy has no method for view")
        ->and($byType[$keys['view']]->file)->toBe('app/Policies/Blog/PostPolicy.php');
});

it('says after the command what the model still waits for', function (): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    finProtectorCallWritten($tree, $model, $policy);
    $tree->cachedConfig(listsProvider: false);
    finProtectorNewProcess($tree);

    expect(finProtectorCallFound()[0]->wayOut)->toBe('php artisan fin-protector:generate, then run php artisan config:cache');
});

it('hands on what the generator says of a call or an entry it cannot write', function (string $case): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    finProtectorCallWritten($tree, $model, $policy);

    if ($case === 'the call') {
        finProtectorCallProvider($tree, [], loaded: false, before: "        if (! \$this->app->isLocal()) {\n            return;\n        }\n");
    } else {
        $tree->withoutProviders();
    }

    finProtectorNewProcess($tree);

    expect(finProtectorCallFound()[0]->wayOut)->toBe($case === 'the call'
        ? FIN_PROTECTOR_PROVIDER.": boot() returns before its end: add Gate::policy(\\{$model}::class, \\{$policy}::class); to a provider's boot()"
        : "there is no bootstrap/providers.php: add {$tree->providerClass()}::class to the providers list in config/app.php");
})->with(['the call', 'the entry']);

it('names the line to take out where the provider names another class for the model', function (): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    finProtectorCallWritten($tree, $model, $policy);
    finProtectorCallProvider($tree, [$model => $tree->root.'Policies\\EarlierPolicy'], loaded: false);
    finProtectorNewProcess($tree);

    $found = array_column(finProtectorCallFound(), null, 'subject')[$model];

    expect($found->wayOut)->toBe(FIN_PROTECTOR_PROVIDER." names {$tree->root}Policies\\EarlierPolicy for the model: take that line out, then run php artisan fin-protector:generate");
});

it('says to register a package\'s model by hand where no call is planned for it, and to build the class map again where an app model waits for it', function (string $case): void {
    if ($case === 'a package\'s model') {
        [$tree, $model, $policy] = finProtectorCallMedia();
        $flat = $tree->model('Models\\Media');
        $root = $tree->root;
        Gate::guessPolicyNamesUsing(static fn (string $class): string => $root.'Policies\\'.class_basename($class).'Policy');
        $tree->policy('Policies\\MediaPolicy', finProtectorPolicyCode($root.'Policies\\MediaPolicy', '', []));
        finProtectorCallWritten($tree, $model, $policy);
        finProtectorNewProcess($tree);

        $found = finProtectorCallFound();

        expect($flat)->not->toBe($model)
            ->and($found[0]->wayOut)->toBe('register it with Gate::policy()');

        return;
    }

    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model, only: ['viewAny']);

    // The loader looked for the policy before its file was there, as an authoritative one does until its map is built again.
    expect(app(PolicyPlanner::class)->plan()[0]->gave)->toBeNull();

    $tree->policy('Policies\\PostPolicy', app(PolicyText::class)->newFile($tree->root.'Policies\\PostPolicy', $model, BaseUser::class, ['viewAny' => 'post.viewAny']));

    $loader = new ClassLoader('/srv/fin-protector-authoritative/vendor');
    $loader->setClassMapAuthoritative(true);
    $loader->register();

    try {
        $found = finProtectorCallFound();
    } finally {
        $loader->unregister();
    }

    expect(finProtectorCallList($found))->toBe([['policy-not-in-force', $model]])
        ->and($found[0]->wayOut)->toBe('run composer dump-autoload');
})->with(['a package\'s model', 'an app model']);

it('finds a call whose policy class is gone for a model no resource shows, and says nothing of one whose class is there', function (): void {
    $tree = HostTree::make();
    $hidden = $tree->model('Models\\Hidden');
    $forgotten = $tree->model('Models\\Forgotten');
    $policy = $tree->root.'Policies\\HiddenPolicy';
    $gone = $tree->root.'Policies\\GonePolicy';
    $tree->policy($policy, finProtectorPolicyCode($policy, ''));
    finProtectorCallProvider($tree, [$hidden => $policy, $forgotten => $gone], loaded: false);

    // Another registration stands for the first, so its call is outranked. No resource shows either model.
    Gate::policy($hidden, BaseUser::class);

    $found = finProtectorCallFound();

    expect(finProtectorCallList($found))->toBe([['policy-class-gone', $forgotten]])
        ->and($found[0]->level())->toBe(CheckLevel::Error)
        ->and($found[0]->text)->toBe(FIN_PROTECTOR_PROVIDER." registers {$gone} for it, and that class does not exist")
        ->and($found[0]->wayOut)->toBe('take the line out of '.FIN_PROTECTOR_PROVIDER)
        ->and($found[0]->file)->toBe(FIN_PROTECTOR_PROVIDER)
        ->and($found[0]->model)->toBe($forgotten);

    // Once a resource shows the two, the outranked call is found. The provider is not loaded, so Laravel gives the other model no policy: that is a second thing, and the line in the provider stays one.
    $tree->resource($hidden, only: ['viewAny']);
    $tree->resource($forgotten, only: ['viewAny']);

    expect(finProtectorCallList(finProtectorCallFound()))->toContain(['call-outranked', $hidden])->toContain(['no-policy', $forgotten])->toContain(['policy-class-gone', $forgotten]);
});

it('finds a call whose policy class is gone for a model that has another policy in force, with the line alone as the way out', function (): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    $other = $tree->root.'Policies\\Listening\\MediaPolicy';
    finProtectorCallWritten($tree, $model, $other);
    finProtectorCallProvider($tree, [$model => $policy]);
    Gate::policy($model, $other);
    finProtectorNewProcess($tree);

    $found = finProtectorCallFound();

    expect(finProtectorCallList($found))->toBe([['policy-class-gone', $model]])
        ->and($found[0]->wayOut)->toBe('take the line out of '.FIN_PROTECTOR_PROVIDER);
});

it('finds one line for a gone class the provider names twice, and leaves it to the policy that is not in force where there is one', function (): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    $gone = $tree->root.'Policies\\EarlierPolicy';
    $forgotten = $tree->root.'Models\\Forgotten';
    $line = "        Gate::policy(\\{$forgotten}::class, \\{$gone}::class);\n";
    finProtectorCallWritten($tree, $model, $policy);
    finProtectorCallProvider($tree, [$model => $gone], loaded: false, before: $line.$line);
    finProtectorNewProcess($tree);

    expect(finProtectorCallList(finProtectorCallFound()))->toEqualCanonicalizing([['policy-not-in-force', $model], ['policy-class-gone', $forgotten]]);
});

it('leaves the call to a package\'s model with no policy whose own policy waits for that line to go', function (): void {
    [$tree, $model] = finProtectorCallMedia();
    finProtectorCallProvider($tree, [$model => $tree->root.'Policies\\EarlierPolicy'], loaded: false);

    expect(finProtectorCallList(finProtectorCallFound()))->toBe([['no-policy', $model]]);
});

it('says nothing of a call that names the policy the run writes for the model: the missing policy is the one finding', function (bool $isPackages): void {
    [$tree, $model, $policy] = finProtectorCallMedia();

    if (! $isPackages) {
        $tree = HostTree::make();
        $model = $tree->model('Models\\Post');
        $policy = $tree->root.'Policies\\PostPolicy';
        $tree->resource($model, only: ['viewAny']);
    }

    // The call is right, in whatever case it writes the class, and the file is not there. A call to another class for the model is still one to take out.
    finProtectorCallProvider($tree, [$model => $policy, strtolower($model) => strtolower($policy)], loaded: false);

    expect(finProtectorCallList(array_values(array_filter(finProtectorCallFound(), static fn (CheckFinding $finding): bool => $finding->model === $model || strtolower((string) $finding->model) === strtolower($model)))))->toBe([['no-policy', $model]]);

    finProtectorCallProvider($tree, [$model => $policy, strtolower($model) => $tree->root.'Policies\\EarlierPolicy'], loaded: false);

    expect(finProtectorCallList(array_values(array_filter(finProtectorCallFound(), static fn (CheckFinding $finding): bool => strtolower((string) $finding->model) === strtolower($model)))))->toBe([['no-policy', $model], ['policy-class-gone', strtolower($model)]]);
})->with(['a package\'s model' => [true], 'an app\'s model' => [false]]);

it('finds one thing about a model whose gone class Laravel met, also where the provider writes the model in another case', function (): void {
    [$tree, $model, $policy] = finProtectorCallMedia();
    finProtectorCallProvider($tree, [strtolower($model) => $policy]);
    Gate::policy($model, $policy);

    $found = finProtectorCallFound();

    expect(finProtectorCallList($found))->toBe([['policy-class-gone', $model]])
        ->and($found[0]->wayOut)->toBe('take the line out of '.FIN_PROTECTOR_PROVIDER.', then run php artisan fin-protector:generate Media');
});

it('fails a run on such a call, accepts it by the model the call names, and has it in --json', function (): void {
    $tree = HostTree::make();
    $forgotten = $tree->root.'Models\\Forgotten';
    finProtectorCallProvider($tree, [$forgotten => $tree->root.'Policies\\GonePolicy']);

    [$exit, $lines] = finProtectorCheck();
    [, , $json] = finProtectorCheck(['--json' => true]);
    $said = json_decode($json, true, flags: JSON_THROW_ON_ERROR)['findings'];

    expect($exit)->toBe(1)
        ->and($lines[0])->toStartWith("Error {$forgotten} ")
        // Beside the error stands the note on each of the test base's two panels, which ask for no access permission.
        ->and(end($lines))->toBe('1 error, 0 warnings, 1 note.')
        ->and(array_column($said, 'type'))->toBe(['policy-class-gone', 'panel-open', 'panel-open'])
        ->and([$said[0]['level'], $said[0]['type'], $said[0]['subject'], $said[0]['file'], $said[0]['way_out']])->toBe(['error', 'policy-class-gone', $forgotten, FIN_PROTECTOR_PROVIDER, 'take the line out of '.FIN_PROTECTOR_PROVIDER]);

    config()->set('fin-protector.check.accept', ['policy-class-gone' => ['\\'.strtolower($forgotten)]]);

    [$exit, $lines] = finProtectorCheck(['--strict' => true]);

    expect($exit)->toBe(0)->and(end($lines))->toBe('0 errors, 0 warnings, 1 note. 1 accepted.');
});

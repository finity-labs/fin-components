<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\RegistrationState;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Generator\ProviderText;
use FinityLabs\FinProtector\Generator\Registration;
use FinityLabs\FinProtector\Generator\RegistrationApplier;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\PermissionRegistrar;

/**
 * The registration through the command: fin-protector:generate writes the
 * provider that registers its policies, adds the provider to the app's
 * list, prints what it did, and says where a written policy is still not in
 * force and what mends it.
 *
 * Every test builds a host's project in a tree of its own and runs the
 * command as a developer types it. The fresh process a run starts is faked
 * by its pattern, with the lines the hidden command would print; the lint
 * the writer runs over a changed file stays a real process. Where a test
 * lists every line of a run, that list is the whole output.
 */

/**
 * A tree with one model of a package and its resource, which declares
 * viewAny and view. Returns the tree, the model, the class of the policy a
 * run writes for it, and the resource.
 *
 * @return array{0: HostTree, 1: class-string, 2: string, 3: class-string}
 */
function finProtectorRegHost(): array
{
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $resource = $tree->resource($media, only: ['viewAny', 'view']);

    return [$tree, $media, $tree->root.'Policies\\Vendor\\Media\\MediaPolicy', $resource];
}

/**
 * The policy an earlier run wrote for a model, put at its place by hand:
 * the generator's own text for the resource's keys, without the abilities
 * named in $without. Returns the file's path.
 *
 * @param  list<string>  $without
 */
function finProtectorRegPolicyOnDisk(HostTree $tree, string $model, string $resource, string $class, array $without = []): string
{
    $keys = array_diff_key(finProtectorKeysOf($tree, $resource), array_flip($without));

    return $tree->policy($class, app(PolicyText::class)->newFile($class, $model, BaseUser::class, $keys));
}

/**
 * A provider of the generator's name as a host keeps it: the lines given as
 * the body of boot().
 */
function finProtectorRegProviderWith(HostTree $tree, string $boot): string
{
    return "<?php\n\nnamespace {$tree->root}Providers;\n\nuse Illuminate\\Support\\Facades\\Gate;\nuse Illuminate\\Support\\ServiceProvider;\n\n"
        ."class ProtectorPolicyServiceProvider extends ServiceProvider\n{\n    public function boot(): void\n    {\n{$boot}    }\n}\n";
}

/**
 * One call as the generator writes it into boot().
 */
function finProtectorRegCall(string $model, string $policy): string
{
    return "        Gate::policy(\n            \\{$model}::class,\n            \\{$policy}::class,\n        );\n";
}

/**
 * The tree's provider list with the generator's provider added to it.
 */
function finProtectorRegListed(HostTree $tree): string
{
    return "<?php\n\nuse {$tree->root}Providers\\AppServiceProvider;\nuse {$tree->root}Providers\\ProtectorPolicyServiceProvider;\n\nreturn [\n    AppServiceProvider::class,\n    ProtectorPolicyServiceProvider::class,\n];\n";
}

/**
 * What the fresh process says where Laravel has each given policy in force
 * for its model, from the policy's own file. Read when the process starts,
 * so every method the run wrote counts as callable.
 *
 * @param  array<string, string>  $policies  model => policy class, each a class of the tree
 *
 * @return Closure(): string
 */
function finProtectorRegInForce(HostTree $tree, array $policies): Closure
{
    return static function () use ($tree, $policies): string {
        $lines = '';

        foreach ($policies as $model => $class) {
            $lines .= finProtectorStateFor($model, $class, $tree->path('app/'.str_replace('\\', '/', substr($class, strlen($tree->root))).'.php'));
        }

        return $lines.finProtectorStateDone();
    };
}

/**
 * What a new process has once the list names the provider: a loader that
 * remembers nothing, a registry that reads again, and the provider's calls
 * made.
 */
function finProtectorRegBooted(HostTree $tree): void
{
    finProtectorNewProcess($tree);

    require_once $tree->path('app/Providers/ProtectorPolicyServiceProvider.php');

    app()->register($tree->providerClass());
}

/**
 * Runs $run while a loader is registered that answers from its class map
 * alone, as an optimized, authoritative autoload dump registers one. Its
 * map holds the classes given, each with its file.
 *
 * @param  array<string, string>  $held  class => file
 * @param  Closure(): mixed  $run
 */
function finProtectorRegUnderClassMap(HostTree $tree, array $held, Closure $run): mixed
{
    $loader = new ClassLoader($tree->path('authoritative/vendor'));
    $loader->setClassMapAuthoritative(true);
    $loader->addClassMap($held);
    $loader->register();

    try {
        return $run();
    } finally {
        $loader->unregister();
    }
}

/**
 * The role model, and the role screen put on the desk panel by the plugin,
 * with the option that registers the shipped role policy on or off.
 */
function finProtectorRegRoleOnDesk(bool $registersRolePolicy): string
{
    Filament::getPanel('desk')->plugin(FinProtectorPlugin::make()->registerRolePolicy($registersRolePolicy));

    app(PermissionRegistry::class)->forget();

    return app(PermissionRegistrar::class)->getRoleClass();
}

function finProtectorRegAsRoot(): bool
{
    return function_exists('posix_geteuid') && posix_geteuid() === 0;
}

/**
 * Every file of the tree with the checksum of its content, by its path
 * from the tree's folder.
 *
 * @return array<string, string>
 */
function finProtectorRegFiles(HostTree $tree): array
{
    $files = [];

    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree->path(), FilesystemIterator::SKIP_DOTS));

    /** @var SplFileInfo $item */
    foreach ($items as $item) {
        if ($item->isFile()) {
            $files[substr($item->getPathname(), strlen($tree->path()) + 1)] = (string) hash_file('sha256', $item->getPathname());
        }
    }

    ksort($files);

    return $files;
}

/**
 * The lines of a run that hold none of the words given.
 *
 * @param  list<string>  $lines
 * @param  list<string>  $words
 */
function finProtectorRegHoldsNone(array $lines, array $words): bool
{
    foreach ($lines as $line) {
        foreach ($words as $word) {
            if (str_contains($line, $word)) {
                return false;
            }
        }
    }

    return true;
}

// ---- written, listed, in force --------------------------------------------------------------------------------------

it('writes the provider and lists it for a package\'s model, and prints both', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $list = (string) file_get_contents($tree->path('bootstrap/providers.php'));
    $listed = require $tree->path('bootstrap/providers.php');

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    // The rows are not put in place here: the run's own row line shows where the registration's lines stand (L55).
    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/Vendor/Media/MediaPolicy.php 2 methods; a policy that only a panel registers is not seen from the console',
            "Registered {$media} {$policy} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
            'Rows web 2 created',
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ]);

    $written = (string) file_get_contents($tree->path($provider));
    $after = (string) file_get_contents($tree->path('bootstrap/providers.php'));

    // The provider is the text the generator has for it, with the one call.
    expect($written)->toBe(app(ProviderText::class)->newFile($tree->providerClass(), [new Registration($media, $policy, RegistrationState::Due)]))
        ->and($written)->toContain(finProtectorRegCall($media, $policy))
        ->and(finProtectorLint($written))->toBe('ok')
        // The list is the old list plus the entry, and without the entry its bytes are the old bytes.
        ->and($listed)->toBe([$tree->root.'Providers\\AppServiceProvider'])
        ->and(require $tree->path('bootstrap/providers.php'))->toBe([$tree->root.'Providers\\AppServiceProvider', $tree->providerClass()])
        ->and($after)->toBe(finProtectorRegListed($tree))
        ->and(str_replace(["use {$tree->root}Providers\\ProtectorPolicyServiceProvider;\n", "    ProtectorPolicyServiceProvider::class,\n"], '', $after))->toBe($list)
        ->and(finProtectorLint($after))->toBe('ok');
});

it('keeps the note about the console on the line of a model whose policy it registers, and does not count that model as one to look at, in a dry run and in the real run', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    $console = 'a policy that only a panel registers is not seen from the console';

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines[0])->toBe("Would create app/Policies/Vendor/Media/MediaPolicy.php 2 methods; {$console}")
        ->and(end($lines))->toBe('1 model: 1 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped.');

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines[0])->toBe("Created app/Policies/Vendor/Media/MediaPolicy.php 2 methods; {$console}")
        ->and(end($lines))->toBe('1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped.');
});

it('counts a package\'s model with no policy as one to look at in production, where nothing registers it', function (): void {
    [, $media] = finProtectorRegHost();

    app()->detectEnvironment(static fn (): string => 'production');

    finProtectorRowsInPlace();

    Process::fake(['*' => static fn () => Process::result('')]);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines[0])->toBe('Missing app/Policies/Vendor/Media/MediaPolicy.php not created in production: 2 methods; a policy that only a panel registers is not seen from the console')
        ->and($lines[1])->toBe("Missing app/Providers/ProtectorPolicyServiceProvider.php not registered in production: {$media}")
        ->and($lines[count($lines) - 2])->toBe('1 model: 1 missing, 0 kept, 0 skipped. 1 to look at.')
        ->and(end($lines))->toBe('Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.');

    Process::assertNothingRan();
});

it('counts a model whose policy it registers once where the plan also refuses an ability a method', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $policy = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';

    $tree->resource($media, only: ['viewAny'], add: ['before']);

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines[0])->toContain('before cannot be a method name')
        ->and($lines)->toContain("Would register {$media} {$policy} in {$provider}")
        ->and($lines[count($lines) - 2])->toBe('1 model: 1 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped. 1 to look at.')
        ->and(end($lines))->toBe('A run would leave open: 1 error, 0 warnings.');

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines[0])->toContain('before cannot be a method name')
        ->and($lines)->toContain("Registered {$media} {$policy} in {$provider}")
        ->and($lines[count($lines) - 2])->toBe('1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.')
        ->and(end($lines))->toBe('Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.');
});

it('brings the policy into force: registered, the written provider makes Laravel give the generated policy, refuse a user without the key and let a user with it in', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    // The run creates the rows too: the key a user holds below is the run's own row.
    [$exit] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and(Gate::getPolicyFor($media))->toBeNull();

    finProtectorRegBooted($tree);

    $given = Gate::getPolicyFor($media);

    expect($given)->toBeObject()
        ->and($given::class)->toBe($policy)
        ->and((new ReflectionClass($policy))->getFileName())->toBe($tree->path('app/Policies/Vendor/Media/MediaPolicy.php'));

    $key = finProtectorEntry($resource, 'desk')->keys['viewAny'];

    $without = User::create(['name' => 'Without', 'email' => 'without@example.test']);
    $with = User::create(['name' => 'With', 'email' => 'with@example.test']);

    $with->givePermissionTo($key);

    expect(Gate::forUser($without)->denies('viewAny', $media))->toBeTrue()
        ->and(Gate::forUser($with)->allows('viewAny', $media))->toBeTrue()
        // The other ability's key is not held: each method asks for its own.
        ->and(Gate::forUser($with)->denies('view', new $media))->toBeTrue();
});

it('writes no provider and touches no list where no line is due', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post, only: ['viewAny']);

    $list = (string) file_get_contents($tree->path('bootstrap/providers.php'));
    $before = $tree->hash();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    // An app model under Laravel's own rule: its policy sits where Laravel looks.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Would create app/Policies/PostPolicy.php 1 method',
            'A run would close 1 resource that is open to every panel user.',
            'No role holds any of their permissions.',
            'Dry run: nothing was written.',
            '1 model: 1 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped.',
        ])
        ->and($tree->hash())->toBe($before);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/PostPolicy.php 1 method',
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ])
        ->and(file_exists($tree->path('app/Providers/ProtectorPolicyServiceProvider.php')))->toBeFalse()
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe($list);
});

// ---- later runs -----------------------------------------------------------------------------------------------------

it('changes no byte of the provider or the list on a second run, and prints nothing about them', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    expect(finProtectorGenerate()[0])->toBe(0);

    $written = $tree->hash();

    // The second run is a new process: the list names the provider, so its call is made.
    finProtectorRegBooted($tree);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Nothing to generate.',
            '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.',
        ])
        ->and($tree->hash())->toBe($written);

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and(finProtectorRegHoldsNone($lines, ['Registered', 'Would register', 'Listed', 'Would list', 'ProtectorPolicyServiceProvider']))->toBeTrue()
        ->and($tree->hash())->toBe($written);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('adds one line for a new policy and keeps every line that was there, a developer\'s own and one whose model is gone', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    $video = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Video');
    $videoPolicy = $tree->root.'Policies\\Vendor\\Media\\VideoPolicy';

    $tree->resource($video, only: ['viewAny']);

    // An earlier run's call, a line of the developer's own, and a call for a model that is gone.
    $kept = finProtectorRegCall($media, $policy)
        ."        Gate::policy(\\Acme\\Ledger\\Entry::class, \\App\\Policies\\EntryPolicy::class);\n"
        ."        Gate::policy(\\Acme\\Gone\\Models\\Thing::class, \\{$tree->root}Policies\\Vendor\\Gone\\ThingPolicy::class);\n";

    $source = finProtectorRegProviderWith($tree, $kept);

    $tree->provider($source);
    $tree->providers(finProtectorRegListed($tree));

    // A new process makes the listed provider's calls: the first model's policy is in force.
    Gate::policy($media, $policy);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$video => $videoPolicy]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/Vendor/Media/VideoPolicy.php 1 method; a policy that only a panel registers is not seen from the console',
            "Registered {$video} {$videoPolicy} in {$provider}",
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 1 created, 0 added to, 0 replaced, 1 kept, 0 skipped.',
            // The two kept calls that name a policy class that does not exist. No resource shows either model.
            'Still open: 2 errors, 0 warnings. Run php artisan fin-protector:check.',
        ])
        // The new call stands after every line that was there, and no other byte changed.
        ->and(file_get_contents($tree->path($provider)))->toBe(str_replace($kept, $kept.finProtectorRegCall($video, $videoPolicy), $source))
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe(finProtectorRegListed($tree));
});

it('adds the line to a class of that name that is in the app already, at the end of its boot()', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $kept = "        \$this->loadViewsFrom(__DIR__, 'shop');\n";
    $source = finProtectorRegProviderWith($tree, $kept);

    $tree->provider($source);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/Vendor/Media/MediaPolicy.php 2 methods; a policy that only a panel registers is not seen from the console',
            "Registered {$media} {$policy} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ])
        ->and(file_get_contents($tree->path($provider)))->toBe(str_replace($kept, $kept.finProtectorRegCall($media, $policy), $source))
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe(finProtectorRegListed($tree));
});

it('puts a deleted line back on the next run', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    expect(finProtectorGenerate()[0])->toBe(0);

    $written = (string) file_get_contents($tree->path($provider));

    // The developer deletes the call. Nothing is stored that could tell a deleted line from one never written (L46).
    $tree->provider(str_replace(finProtectorRegCall($media, $policy), '', $written));

    expect(file_get_contents($tree->path($provider)))->not->toContain('Gate::policy(');

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Registered {$media} {$policy} in {$provider}",
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.',
        ])
        // The call is back, and the list is as the first run left it.
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorRegCall($media, $policy))
        ->and(substr_count((string) file_get_contents($tree->path($provider)), 'Gate::policy('))->toBe(1)
        ->and(finProtectorLint((string) file_get_contents($tree->path($provider))))->toBe('ok')
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe(finProtectorRegListed($tree));
});

it('plans neither a file nor a line for a model whose policy the developer registered by hand', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $resource = $tree->resource($media, only: ['viewAny']);
    $keys = finProtectorKeysOf($tree, $resource);

    // The way out the docs name: a policy of the developer's own, registered in a provider of their own.
    $class = $tree->root.'Policies\\MediaRules';

    $tree->policy('Policies\\MediaRules', finProtectorPolicyCode($class, finProtectorMethods($keys), [User::class]));

    Gate::policy($media, $class);

    finProtectorRowsInPlace();

    $before = $tree->hash();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $class]));

    foreach ([['--dry-run' => true], []] as $parameters) {
        [$exit, $lines] = finProtectorGenerate($parameters);

        expect($exit)->toBe(0)
            ->and($lines)->toBe([
                'Nothing to generate.',
                $parameters === []
                    ? '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.'
                    : '1 model: 0 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped.',
            ])
            ->and($tree->hash())->toBe($before);
    }

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);
});

it('adds the entry for a provider file that is there and not listed', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    $source = app(ProviderText::class)->newFile($tree->providerClass(), [new Registration($media, $policy, RegistrationState::Due)]);

    $tree->provider($source);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Listed {$provider} bootstrap/providers.php",
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.',
        ])
        ->and(file_get_contents($tree->path($provider)))->toBe($source)
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe(finProtectorRegListed($tree));
});

// ---- what is not registered -----------------------------------------------------------------------------------------

it('writes no line for a policy file that could not be written', function (): void {
    [$tree, $media] = finProtectorRegHost();

    $list = (string) file_get_contents($tree->path('bootstrap/providers.php'));

    // The folder the policy goes under is read-only.
    mkdir($tree->path('app/Policies'), 0777, true);
    chmod($tree->path('app/Policies'), 0555);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($media).finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            "Skipped {$media} not written: the folder is not writable; a policy that only a panel registers is not seen from the console",
            '1 model: 0 created, 0 added to, 0 replaced, 0 kept, 1 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(file_exists($tree->path('app/Providers/ProtectorPolicyServiceProvider.php')))->toBeFalse()
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe($list);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);
})->skip(fn (): bool => finProtectorRegAsRoot(), 'root writes to a read-only folder');

it('registers a policy whose add could not be written, as it is', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';

    // The policy is written, is not in force, and lacks view. Its file is read-only.
    $path = finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy, ['view']);
    $source = (string) file_get_contents($path);

    chmod($path, 0444);

    finProtectorRowsInPlace();

    // The fresh process as it would answer: the policy is in force, and the method that was not added is not among its callable ones.
    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($media, $policy, $path, ['viewAny']).finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            "Skipped {$media} not written: the file is not writable",
            "Registered {$media} {$policy} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 0 created, 0 added to, 0 replaced, 0 kept, 1 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(finProtectorRegHoldsNone($lines, ['Not callable']))->toBeTrue()
        ->and(file_get_contents($path))->toBe($source)
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorRegCall($media, $policy));

    // The next run: the file can be written again, and the policy is in force and loaded, as a fresh process has it.
    chmod($path, 0644);

    finProtectorRegBooted($tree);

    expect(Gate::getPolicyFor($media)::class)->toBe($policy);

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Added {$file} view",
            'Laravel resolves the written policy for 1 of 1 models.',
            '1 model: 0 created, 1 added to, 0 replaced, 0 kept, 0 skipped.',
        ])
        ->and(file_get_contents($path))->toContain('function view(');
})->skip(fn (): bool => finProtectorRegAsRoot(), 'root writes to a read-only file');

it('never edits the host\'s own provider', function (string $case): void {
    [$tree, $media, , $resource] = finProtectorRegHost();

    $own = $tree->provider(
        "<?php\n\nnamespace {$tree->root}Providers;\n\nuse Illuminate\\Support\\ServiceProvider;\n\nclass AppServiceProvider extends ServiceProvider\n{\n    public function boot(): void\n    {\n        //\n    }\n}\n",
        'AppServiceProvider',
    );

    $before = hash_file('sha256', $own);

    if ($case === 'a provider whose boot() cannot be edited') {
        $tree->provider(finProtectorRegProviderWith($tree, "        if (! \$this->app->isLocal()) {\n            return;\n        }\n"));
    }

    if ($case === 'a provider that does not parse') {
        $tree->provider("<?php\n\nclass {\n");
    }

    if ($case === 'a provider\'s folder that is not writable') {
        chmod($tree->path('app/Providers'), 0555);
    }

    if ($case === 'no provider list') {
        $tree->withoutProviders();
    }

    if ($case === 'a list that cannot be read') {
        $tree->providers("<?php\n\nreturn array_merge([\n    {$tree->root}Providers\\AppServiceProvider::class,\n], []);\n");
    }

    if ($case === 'a policy that is written and not in force') {
        finProtectorRegPolicyOnDisk($tree, $media, $resource, $tree->root.'Policies\\Vendor\\Media\\MediaPolicy');
    }

    if ($case === 'production') {
        $this->app['env'] = 'production';
    }

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($media).finProtectorStateDone());

    $parameters = $case === 'a dry run' ? ['--dry-run' => true] : [];

    finProtectorGenerate($parameters);

    expect(hash_file('sha256', $own))->toBe($before);

    finProtectorNewProcess($tree);

    finProtectorGenerate($parameters);

    expect(hash_file('sha256', $own))->toBe($before);
})->with([
    'a first run and the next' => ['a first run and the next'],
    'a dry run' => ['a dry run'],
    'production' => ['production'],
    'a policy that is written and not in force' => ['a policy that is written and not in force'],
    'a provider whose boot() cannot be edited' => ['a provider whose boot() cannot be edited'],
    'a provider that does not parse' => ['a provider that does not parse'],
    'a provider\'s folder that is not writable' => ['a provider\'s folder that is not writable'],
    'no provider list' => ['no provider list'],
    'a list that cannot be read' => ['a list that cannot be read'],
]);

it('writes nothing of it in production: a Missing line each, and exit 1', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $list = (string) file_get_contents($tree->path('bootstrap/providers.php'));

    $this->app['env'] = 'production';

    finProtectorRowsInPlace();

    $before = $tree->hash();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            'Missing app/Policies/Vendor/Media/MediaPolicy.php not created in production: 2 methods; a policy that only a panel registers is not seen from the console',
            "Missing {$provider} not registered in production: {$media}",
            "Missing {$provider} not listed in production",
            'Production: no file was written.',
            '1 model: 1 missing, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and($tree->hash())->toBe($before)
        ->and(file_exists($tree->path($provider)))->toBeFalse()
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe($list);

    // The policy's file came with the deploy, and the provider did not: the call and the entry are what is missing.
    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            "Missing {$provider} not registered in production: {$media}",
            "Missing {$provider} not listed in production",
            'Production: no file was written.',
            '1 model: 0 missing, 1 kept, 0 skipped.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and($tree->hash())->toBe($before);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);
});

it('registers nothing with --rows', function (): void {
    [$tree] = finProtectorRegHost();

    $before = $tree->hash();

    Process::fake(['*' => static fn () => Process::result('')]);

    foreach ([['--rows' => true, '--dry-run' => true], ['--rows' => true]] as $parameters) {
        [$exit, $lines] = finProtectorGenerate([...$parameters, '-v' => true]);

        expect($exit)->toBe(0)
            ->and(finProtectorRegHoldsNone($lines, ['Registered', 'Would register', 'Listed', 'Would list', 'Created app', 'Would create']))->toBeTrue()
            ->and($tree->hash())->toBe($before);
    }

    Process::assertNothingRan();
});

// ---- what cannot be written -----------------------------------------------------------------------------------------

/**
 * A run on a host whose provider cannot take the call: the dry run, the
 * real run and the next run each print the call to add, name the policy as
 * not in force, count one to look at, end with 0 and change nothing.
 *
 * @param  Closure(HostTree): mixed  $block  what stands in the way, set up in the tree
 * @param  string|null  $reason  the reason as the line says it, or null where the words are the token editor's
 */
function finProtectorRegExpectCallToAdd(Closure $block, ?string $reason): void
{
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';
    $toAdd = ": add Gate::policy(\\{$media}::class, \\{$policy}::class); to a provider's boot()";

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    $block($tree);

    finProtectorRowsInPlace();

    $before = $tree->hash();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    foreach ([['--dry-run' => true], [], []] as $parameters) {
        [$exit, $lines] = finProtectorGenerate($parameters);

        expect($exit)->toBe(0)
            ->and($lines)->toHaveCount(4)
            ->and($lines[0])->toBe("Kept {$file} not in force: Laravel gives no policy for {$media}")
            ->and($lines[1])->toStartWith("Not registered {$media} ".($reason ?? 'app/Providers/ProtectorPolicyServiceProvider.php '))
            ->and($lines[1])->toEndWith($toAdd)
            ->and($lines[2])->toBe($parameters === []
                ? '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped. 1 to look at.'
                : '1 model: 0 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped. 1 to look at.')
            ->and($lines[3])->toBe($parameters === [] ? 'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.' : 'A run would leave open: 1 error, 0 warnings.')
            ->and($tree->hash())->toBe($before);

        if ($reason !== null) {
            expect($lines[1])->toBe("Not registered {$media} {$reason}{$toAdd}");
        }

        finProtectorNewProcess($tree);
    }

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);
}

it('prints the call to add where boot() cannot be edited, names the policy as not in force, counts one to look at and ends with 0', function (): void {
    finProtectorRegExpectCallToAdd(
        static fn (HostTree $tree): string => $tree->provider(finProtectorRegProviderWith($tree, "        if (! \$this->app->isLocal()) {\n            return;\n        }\n")),
        'app/Providers/ProtectorPolicyServiceProvider.php: boot() returns before its end',
    );
});

it('prints the call to add where the provider\'s file does not parse, names the policy as not in force, counts one to look at and ends with 0', function (): void {
    finProtectorRegExpectCallToAdd(static fn (HostTree $tree): string => $tree->provider("<?php\n\nclass {\n"), null);
});

it('prints the call to add where the provider\'s folder is not writable, names the policy as not in force, counts one to look at and ends with 0', function (): void {
    finProtectorRegExpectCallToAdd(static fn (HostTree $tree): bool => chmod($tree->path('app/Providers'), 0555), 'the folder is not writable');
})->skip(fn (): bool => finProtectorRegAsRoot(), 'root writes to a read-only folder');

it('prints in a dry run the line the real run prints where the writer would refuse', function (string $case): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $call = ": add Gate::policy(\\{$media}::class, \\{$policy}::class); to a provider's boot()";

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    if ($case === 'the provider\'s file is read-only') {
        chmod($tree->provider(finProtectorRegProviderWith($tree, "        \$this->loadViewsFrom(__DIR__, 'shop');\n")), 0440);
    }

    if ($case === 'the provider\'s folder is read-only') {
        chmod($tree->path('app/Providers'), 0555);
    }

    if ($case === 'the list is read-only') {
        chmod($tree->path('bootstrap/providers.php'), 0440);
    }

    $blocked = match ($case) {
        'the provider\'s file is read-only' => "Not registered {$media} the file is not writable{$call}",
        'the provider\'s folder is read-only' => "Not registered {$media} the folder is not writable{$call}",
        default => "Not listed {$provider} the file is not writable: add {$tree->providerClass()}::class to bootstrap/providers.php",
    };

    // What is blocked gets no line that says it is done or would be.
    $never = $case === 'the list is read-only' ? ['Would list', 'Listed'] : ['Would register', 'Registered', 'Would list', 'Listed'];

    finProtectorRowsInPlace();

    $before = $tree->hash();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($media).finProtectorStateDone());

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($dry)->toContain($blocked)
        ->and(finProtectorRegHoldsNone($dry, $never))->toBeTrue()
        ->and($tree->hash())->toBe($before);

    [$exit, $real] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($real)->toContain($blocked)
        ->and(finProtectorRegHoldsNone($real, $never))->toBeTrue();

    expect(end($dry))->toBe('A run would leave open: 1 error, 0 warnings.')
        ->and(end($real))->toBe('Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.');

    if ($case === 'the list is read-only') {
        // The call is not blocked: both runs name it, and the real run writes the provider and leaves the list.
        expect($dry)->toContain("Would register {$media} {$policy} in {$provider}")
            ->and($real)->toContain("Registered {$media} {$policy} in {$provider}")
            ->and($dry[count($dry) - 2])->toEndWith(' 2 to look at.')
            ->and($real[count($real) - 2])->toEndWith(' 2 to look at.')
            ->and(is_file($tree->path($provider)))->toBeTrue()
            ->and(require $tree->path('bootstrap/providers.php'))->toBe([$tree->root.'Providers\\AppServiceProvider']);
    } else {
        expect($dry[count($dry) - 2])->toEndWith(' 1 to look at.')
            ->and($real[count($real) - 2])->toEndWith(' 1 to look at.')
            ->and($tree->hash())->toBe($before);
    }
})->with([
    'the provider\'s file is read-only' => ['the provider\'s file is read-only'],
    'the provider\'s folder is read-only, and there is no provider file' => ['the provider\'s folder is read-only'],
    'the list is read-only' => ['the list is read-only'],
])->skip(fn (): bool => finProtectorRegAsRoot(), 'root writes to a read-only file');

it('says Not registered where the write is refused when it is made', function (string $case): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $call = ": add Gate::policy(\\{$media}::class, \\{$policy}::class); to a provider's boot()";

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    if ($case === 'the provider changed') {
        $tree->provider(finProtectorRegProviderWith($tree, "        \$this->loadViewsFrom(__DIR__, 'shop');\n"));
    }

    $list = (string) file_get_contents($tree->path('bootstrap/providers.php'));

    // The command leaves no moment between the plan and the write, so the two are called one after the other here.
    $made = app(RegistrationPlanner::class)->plan(finProtectorPlans($tree));
    $lines = app(PlanLines::class);

    // The plan says the call is due, which is what a dry run prints.
    expect($made->of($media)?->state)->toBe(RegistrationState::Due)
        ->and($made->entry)->toBe(RegistrationState::Due)
        ->and($lines->registration($made, PlanLines::DRY_RUN)[0])->toBe(['left' => "Would register {$media}", 'right' => "{$policy} in {$provider}", 'quiet' => false]);

    // Then a file is saved by hand.
    $saved = match ($case) {
        'the provider changed' => finProtectorRegProviderWith($tree, "        \$this->loadViewsFrom(__DIR__, 'shop');\n        // saved in between\n"),
        'a provider appeared' => finProtectorRegProviderWith($tree, "        //\n"),
        default => "<?php\n\nreturn [\n    {$tree->root}Providers\\AppServiceProvider::class,\n    // saved in between\n];\n",
    };

    file_put_contents($tree->path($case === 'the list changed' ? 'bootstrap/providers.php' : $provider), $saved);

    $went = app(RegistrationApplier::class)->apply($made);

    if ($case === 'the list changed') {
        // The provider is written, the entry is not, and the list is as it was saved.
        expect($went->of($media)?->state)->toBe(RegistrationState::Due)
            ->and($went->providerResult)->not->toBeNull()
            ->and(file_get_contents($tree->path($provider)))->toBe($made->providerResult)
            ->and($went->entry)->toBe(RegistrationState::Blocked)
            ->and($went->entryReason)->toBe('bootstrap/providers.php changed since the plan was made')
            ->and($went->listResult)->toBeNull()
            ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe($saved)
            ->and($lines->registration($went, PlanLines::RUN))->toBe([
                ['left' => "Registered {$media}", 'right' => "{$policy} in {$provider}", 'quiet' => false],
                ['left' => "Not listed {$provider}", 'right' => "bootstrap/providers.php changed since the plan was made: add {$tree->providerClass()}::class to bootstrap/providers.php", 'quiet' => false],
            ]);

        return;
    }

    $reason = $provider.($case === 'the provider changed' ? ' changed since the plan was made' : ' appeared since the plan was made');

    // The call is blocked with the reason, the file is as it was saved, and no entry is written for a provider that holds no call.
    expect($went->of($media)?->state)->toBe(RegistrationState::Blocked)
        ->and($went->of($media)?->reason)->toBe($reason)
        ->and($went->providerResult)->toBeNull()
        ->and($went->writes())->toBeFalse()
        ->and(file_get_contents($tree->path($provider)))->toBe($saved)
        ->and($went->entry)->toBeNull()
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe($list)
        ->and($lines->registration($went, PlanLines::RUN))->toBe([
            ['left' => "Not registered {$media}", 'right' => $reason.$call, 'quiet' => false],
        ]);
})->with([
    'the provider changed' => ['the provider changed'],
    'a provider appeared where none was planned to be' => ['a provider appeared'],
    'the list changed' => ['the list changed'],
]);

it('leaves a call that names another policy for the model alone and says so on the model\'s line', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';
    $other = $tree->root.'Policies\\MediaRules';

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    // The provider is there, is not listed, and names another class for the model.
    $source = finProtectorRegProviderWith($tree, "        Gate::policy(\\{$media}::class, \\{$other}::class);\n");

    $tree->provider($source);

    finProtectorRowsInPlace();

    $before = $tree->hash();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    foreach ([['--dry-run' => true], [], []] as $parameters) {
        [$exit, $lines] = finProtectorGenerate($parameters);

        expect($exit)->toBe(0)
            ->and($lines)->toBe([
                "Kept {$file} not in force: Laravel gives no policy for {$media}; {$provider} names {$other} for this model",
                'Nothing to generate.',
                $parameters === []
                    ? '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped. 1 to look at.'
                    : '1 model: 0 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped. 1 to look at.',
                $parameters === [] ? 'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.' : 'A run would leave open: 1 error, 0 warnings.',
            ])
            ->and(file_get_contents($tree->path($provider)))->toBe($source)
            ->and($tree->hash())->toBe($before);

        finProtectorNewProcess($tree);
    }

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);
});

it('says on the line of a policy it creates that the provider names another class for the model', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';
    $other = $tree->root.'Policies\\MediaRules';
    $names = "{$provider} names {$other} for this model";
    $written = 'a policy that only a panel registers is not seen from the console';

    $source = finProtectorRegProviderWith($tree, "        Gate::policy(\\{$media}::class, \\{$other}::class);\n");
    $list = (string) file_get_contents($tree->path('bootstrap/providers.php'));

    $tree->provider($source);

    finProtectorRowsInPlace();

    $before = $tree->hash();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    // The plan is a new file, so it has no note to end: the sentence stands on its own.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Would create {$file} 2 methods; {$names}; {$written}",
            'Dry run: nothing was written.',
            '1 model: 1 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped. 1 to look at.',
            'A run would leave open: 1 error, 0 warnings.',
        ])
        ->and($tree->hash())->toBe($before);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Created {$file} 2 methods; {$names}; {$written}",
            '1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(finProtectorRegHoldsNone($lines, ['not in force']))->toBeTrue()
        ->and(file_get_contents($tree->path($provider)))->toBe($source)
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe($list);

    // The run's one model is not asked about: its call is not this run's.
    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Kept {$file} not in force: Laravel gives no policy for {$media}; {$names}",
            'Nothing to generate.',
            '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(file_get_contents($tree->path($provider)))->toBe($source);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);
});

it('prints the entry to add where the list cannot be read', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';
    $list = "<?php\n\nreturn array_merge([\n    {$tree->root}Providers\\AppServiceProvider::class,\n], []);\n";

    $tree->providers($list);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($media).finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toHaveCount(7)
        ->and($lines[0])->toBe("Created {$file} 2 methods; a policy that only a panel registers is not seen from the console")
        ->and($lines[1])->toBe("Registered {$media} {$policy} in {$provider}")
        ->and($lines[2])->toStartWith("Not listed {$provider} bootstrap/providers.php ")
        ->and($lines[2])->toEndWith(": add {$tree->providerClass()}::class to bootstrap/providers.php")
        // The provider is written and nothing lists it, which the fresh process finds.
        ->and($lines[3])->toBe("Not in force {$file} Laravel gives no policy for {$media}")
        ->and($lines[4])->toBe('Laravel resolves the written policy for 0 of 1 models.')
        // The model once, and the entry.
        ->and($lines[5])->toBe('1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 2 to look at.')
        ->and($lines[6])->toBe('Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.')
        ->and(is_file($tree->path($provider)))->toBeTrue()
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe($list);
});

it('still writes the provider and prints the one entry for config/app.php where the app has no bootstrap/providers.php', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';
    $entry = "Not listed {$provider} there is no bootstrap/providers.php: add {$tree->providerClass()}::class to the providers list in config/app.php";

    $tree->withoutProviders();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($media).finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Would create {$file} 2 methods; a policy that only a panel registers is not seen from the console",
            "Would register {$media} {$policy} in {$provider}",
            $entry,
            'Dry run: nothing was written.',
            '1 model: 1 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped. 2 to look at.',
            'A run would leave open: 1 error, 0 warnings.',
        ]);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Created {$file} 2 methods; a policy that only a panel registers is not seen from the console",
            "Registered {$media} {$policy} in {$provider}",
            $entry,
            "Not in force {$file} Laravel gives no policy for {$media}",
            'Laravel resolves the written policy for 0 of 1 models.',
            '1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 2 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorRegCall($media, $policy))
        ->and(file_exists($tree->path('bootstrap/providers.php')))->toBeFalse()
        ->and(is_dir($tree->path('config')))->toBeFalse();
});

it('adds a later call with no Not listed line once the application loads the provider', function (bool $written): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $video = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Video');
    $videoPolicy = $tree->root.'Policies\\Vendor\\Media\\VideoPolicy';
    $onVideo = $tree->resource($video, only: ['viewAny']);

    // The app is on the older layout. Its owner added the printed entry to config/app.php, so the application loads the provider, and the first model's call is made.
    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    if ($written) {
        finProtectorRegPolicyOnDisk($tree, $video, $onVideo, $videoPolicy);
    }

    $tree->withoutProviders();
    $tree->provider(finProtectorRegProviderWith($tree, finProtectorRegCall($media, $policy)));
    $tree->loadedProvider();

    Gate::policy($media, $policy);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$video => $videoPolicy]));

    // A policy the run creates for a package's model carries the note about the console. The run registers it, so the note is nothing to look at.
    $created = 'app/Policies/Vendor/Media/VideoPolicy.php 1 method; a policy that only a panel registers is not seen from the console';

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...($written ? [] : ["Would create {$created}"]),
            "Would register {$video} {$videoPolicy} in {$provider}",
            'A run would close 1 resource that is open to every panel user.',
            'No role holds any of their permissions.',
            'Dry run: nothing was written.',
            $written
                ? '2 models: 0 to create, 0 to add to, 0 to replace in, 2 kept, 0 skipped.'
                : '2 models: 1 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped.',
        ]);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...($written ? [] : ["Created {$created}"]),
            "Registered {$video} {$videoPolicy} in {$provider}",
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            $written
                ? '2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped.'
                : '2 models: 1 created, 0 added to, 0 replaced, 1 kept, 0 skipped.',
        ])
        ->and(file_get_contents($tree->path($provider)))->toBe(finProtectorRegProviderWith($tree, finProtectorRegCall($media, $policy).finProtectorRegCall($video, $videoPolicy)))
        ->and(file_exists($tree->path('bootstrap/providers.php')))->toBeFalse();
})->with([
    'a second model whose policy is written and not in force' => [true],
    'a second model with no policy file' => [false],
]);

// ---- the waiting phrase ---------------------------------------------------------------------------------------------

it('says before and after the write that a waiting model\'s policy is not in force, with the command that mends it, counts the model once and ends with 0', function (string $case, string $phrase, string $command): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';

    $path = finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    if ($case === 'config') {
        $tree->cachedConfig(listsProvider: false);
    }

    finProtectorRowsInPlace();

    // The fresh process finds what the plan knew: Laravel gives no policy for the model.
    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($media).finProtectorStateDone());

    $run = static fn (array $parameters): array => $case === 'config'
        ? finProtectorGenerate($parameters)
        // The map holds the policy's class and lacks the new provider's.
        : finProtectorRegUnderClassMap($tree, [$policy => $path], static fn (): array => finProtectorGenerate($parameters));

    [$exit, $lines] = $run(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Would register {$media} {$policy} in {$provider}; {$phrase}",
            "Would list {$provider} bootstrap/providers.php",
            'Dry run: nothing was written.',
            '1 model: 0 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped. 1 to look at.',
            'A run would leave open: 1 error, 0 warnings.',
        ]);

    [$exit, $lines] = $run([]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Registered {$media} {$policy} in {$provider}; {$phrase}",
            "Listed {$provider} bootstrap/providers.php",
            "Not in force {$file} Laravel gives no policy for {$media}: {$command}",
            'Laravel resolves the written policy for 0 of 1 models.',
            // The one model, once: for the phrase and for the fresh process's line.
            '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorRegCall($media, $policy))
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe(finProtectorRegListed($tree));
})->with([
    'a cached config that does not list the provider' => ['config', 'the config is cached: run php artisan config:cache', 'run php artisan config:cache'],
    'a class map that lacks the new provider\'s class' => ['map', 'the class map is authoritative: run composer dump-autoload', 'run composer dump-autoload'],
]);

it('holds nothing back under a cached config that lists the provider', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    // A later run: the provider was listed when the config was cached.
    $tree->provider(finProtectorRegProviderWith($tree, "        \$this->loadViewsFrom(__DIR__, 'shop');\n"));
    $tree->providers(finProtectorRegListed($tree));
    $tree->cachedConfig(listsProvider: true);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Would register {$media} {$policy} in {$provider}",
            'A run would close 1 resource that is open to every panel user.',
            'No role holds any of their permissions.',
            'Dry run: nothing was written.',
            '1 model: 0 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped.',
        ]);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Registered {$media} {$policy} in {$provider}",
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.',
        ]);
});

it('says on an app model\'s own line that its new policy waits for composer dump-autoload', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post, only: ['viewAny']);

    $phrase = 'the class map is authoritative: run composer dump-autoload';

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($post).finProtectorStateDone());

    [$exit, $lines] = finProtectorRegUnderClassMap($tree, [], static fn (): array => finProtectorGenerate(['--dry-run' => true]));

    // An app model under Laravel's own rule needs no call, so it has no line of the registration to carry the phrase.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Would create app/Policies/PostPolicy.php 1 method; {$phrase}",
            'Dry run: nothing was written.',
            '1 model: 1 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped. 1 to look at.',
            'A run would leave open: 1 error, 0 warnings.',
        ]);

    [$exit, $lines] = finProtectorRegUnderClassMap($tree, [], static fn (): array => finProtectorGenerate());

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Created app/Policies/PostPolicy.php 1 method; {$phrase}",
            "Not in force app/Policies/PostPolicy.php Laravel gives no policy for {$post}: run composer dump-autoload",
            'Laravel resolves the written policy for 0 of 1 models.',
            '1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(file_exists($tree->path('app/Providers/ProtectorPolicyServiceProvider.php')))->toBeFalse();
});

it('names the command again on a later run', function (string $case): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';
    $post = $tree->model('Models\\Post');

    $tree->resource($post, only: ['viewAny']);

    // Everything is written: both policies, the call and the entry. This process looked for the classes before their files were there, as a process does on every run until what it waits for is mended.
    foreach (finProtectorPlans($tree) as $plan) {
        $tree->file(substr((string) $plan->file, strlen($tree->path()) + 1), (string) $plan->result);
    }

    $tree->provider(app(ProviderText::class)->newFile($tree->providerClass(), [new Registration($media, $policy, RegistrationState::Due)]));
    $tree->providers(finProtectorRegListed($tree));

    app(PermissionRegistry::class)->forget();

    if ($case === 'config') {
        $tree->cachedConfig(listsProvider: false);
    }

    finProtectorRowsInPlace();

    $before = $tree->hash();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($media).finProtectorStateFor($post).finProtectorStateDone());

    [$exit, $lines] = $case === 'config'
        ? finProtectorGenerate()
        : finProtectorRegUnderClassMap($tree, [], static fn (): array => finProtectorGenerate());

    $config = 'the config is cached: run php artisan config:cache';
    $map = 'the class map is authoritative: run composer dump-autoload';

    expect($exit)->toBe(0)
        ->and($lines)->toBe($case === 'config'
            ? [
                // Only the model whose policy the provider registers waits for the config.
                "Kept {$file} not in force: Laravel gives no policy for {$media}; {$config}",
                "Kept app/Policies/PostPolicy.php not in force: Laravel gives no policy for {$post}",
                'Nothing to generate.',
                '2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped. 2 to look at.',
                'Still open: 2 errors, 0 warnings. Run php artisan fin-protector:check.',
            ]
            : [
                // A package's model and an app model: each policy's class is one the map lacks.
                "Kept {$file} not in force: Laravel gives no policy for {$media}; {$map}",
                "Kept app/Policies/PostPolicy.php not in force: Laravel gives no policy for {$post}; {$map}",
                'Nothing to generate.',
                '2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped. 2 to look at.',
                'Still open: 2 errors, 0 warnings. Run php artisan fin-protector:check.',
            ])
        ->and(finProtectorRegHoldsNone($lines, ['Registered', 'Listed']))->toBeTrue()
        ->and($tree->hash())->toBe($before);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);
})->with([
    'a config that is still cached without the provider' => ['config'],
    'a class map that still lacks the policies\' classes' => ['map'],
]);

// ---- the note, and where the hint stays -----------------------------------------------------------------------------

it('drops the planner\'s note in the run that registers', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Would register {$media} {$policy} in {$provider}",
            "Would list {$provider} bootstrap/providers.php",
            'A run would close 1 resource that is open to every panel user.',
            'No role holds any of their permissions.',
            'Dry run: nothing was written.',
            '1 model: 0 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped.',
        ]);

    // The model's own line, which a run shows only when asked for more, says nothing of a policy that is not in force.
    [, $lines] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    expect($lines[0])->toBe("Kept {$file} nothing to add")
        ->and(finProtectorRegHoldsNone($lines, ['not in force']))->toBeTrue();

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Registered {$media} {$policy} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.',
        ]);
});

it('keeps the note, without a hint, where the call cannot be written', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    $tree->provider(finProtectorRegProviderWith($tree, "        if (! \$this->app->isLocal()) {\n            return;\n        }\n"));

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Kept {$file} not in force: Laravel gives no policy for {$media}",
            "Not registered {$media} app/Providers/ProtectorPolicyServiceProvider.php: boot() returns before its end: add Gate::policy(\\{$media}::class, \\{$policy}::class); to a provider's boot()",
            // The model once, for its note and for its Not registered line.
            '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(finProtectorRegHoldsNone($lines, ['register it with']))->toBeTrue();
});

it('keeps Phase 10\'s hint where no call is planned and the written policy is not in force', function (bool $adds): void {
    $tree = HostTree::make();
    $flat = $tree->model('Models\\Media');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $resource = $tree->resource($media, only: ['viewAny', 'view']);

    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';
    $policy = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';
    $root = $tree->root;
    $other = $root.'Policies\\MediaPolicy';

    // A guess of the host's own that only knows flat policies: it gives the package's model the policy of its namesake in the app.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $root.'Policies\\'.class_basename($class).'Policy');

    $path = finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy, $adds ? ['view'] : []);

    $tree->policy('Policies\\MediaPolicy', finProtectorPolicyCode($other, finProtectorMethods(['viewAny' => 'media.viewAny']), [User::class]));

    finProtectorRowsInPlace();

    // The fresh process gives the other policy, as the plan found it.
    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($media, $other, $tree->path('app/Policies/MediaPolicy.php'), ['viewAny']).finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate();

    $note = "not in force: Laravel gives {$other} for {$media}: register it with Gate::policy()";

    expect($flat)->not->toBe($media)
        ->and($exit)->toBe(0)
        ->and($lines)->toBe($adds
            ? [
                "Added {$file} view; {$note}",
                "Not in force {$file} Laravel gives {$other} for {$media}: register it with Gate::policy()",
                'Laravel resolves the written policy for 0 of 1 models.',
                '1 model: 0 created, 1 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
                'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
            ]
            : [
                "Kept {$file} {$note}",
                'Nothing to generate.',
                '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped. 1 to look at.',
                'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
            ])
        // No call is planned over another class in force (lean 5).
        ->and(finProtectorRegHoldsNone($lines, ['Registered', 'Not registered', 'Listed']))->toBeTrue()
        ->and(file_exists($tree->path('app/Providers/ProtectorPolicyServiceProvider.php')))->toBeFalse()
        ->and(is_file($path))->toBeTrue();
})->with([
    'a run that keeps the policy' => [false],
    'a run that adds a method to it' => [true],
]);

// ---- the fresh process ----------------------------------------------------------------------------------------------

it('asks the fresh process about a model whose line it wrote, also where the policy file was there already', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy]));

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    // No policy file was written: the call and the entry were.
    expect($exit)->toBe(0)
        ->and($lines)->toContain("In force {$file} {$policy} for {$media}", 'Laravel resolves the written policy for 1 of 1 models.')
        ->and(finProtectorRegHoldsNone($lines, ['Created', 'Added']))->toBeTrue();

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('asks the fresh process about every model whose call the entry it added brings into force', function (): void {
    [$tree, $media, $policy, $resource] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';
    $videoFile = 'app/Policies/Vendor/Media/VideoPolicy.php';
    $video = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Video');
    $videoPolicy = $tree->root.'Policies\\Vendor\\Media\\VideoPolicy';
    $onVideo = $tree->resource($video, only: ['viewAny']);

    finProtectorRegPolicyOnDisk($tree, $media, $resource, $policy);
    finProtectorRegPolicyOnDisk($tree, $video, $onVideo, $videoPolicy);

    // The provider is there with both calls, and nothing lists it.
    $source = finProtectorRegProviderWith($tree, finProtectorRegCall($media, $policy).finProtectorRegCall($video, $videoPolicy));
    $list = (string) file_get_contents($tree->path('bootstrap/providers.php'));

    $tree->provider($source);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy, $video => $videoPolicy]));

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Would list {$provider} bootstrap/providers.php",
            'A run would close 2 resources that are open to every panel user.',
            'No role holds any of their permissions.',
            'Dry run: nothing was written.',
            '2 models: 0 to create, 0 to add to, 0 to replace in, 2 kept, 0 skipped.',
        ]);

    [, $lines] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    // Neither model's own line holds the planner's note: the entry brings both policies into force.
    expect(array_slice($lines, 0, 3))->toBe([
        "Kept {$file} nothing to add",
        "Kept {$videoFile} nothing to add",
        "Would list {$provider} bootstrap/providers.php",
    ]);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    // No policy file and no call was written, and the process is started all the same.
    expect($exit)->toBe(0)
        ->and(array_slice($lines, 0, 3))->toBe([
            "Kept {$file} nothing to add",
            "Kept {$videoFile} nothing to add",
            "Listed {$provider} bootstrap/providers.php",
        ])
        ->and($lines)->toContain(
            "In force {$file} {$policy} for {$media}",
            "In force {$videoFile} {$videoPolicy} for {$video}",
            'Laravel resolves the written policy for 2 of 2 models.',
            '2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped.',
        )
        ->and(finProtectorRegHoldsNone($lines, ['Registered', 'not in force']))->toBeTrue()
        ->and(file_get_contents($tree->path($provider)))->toBe($source)
        ->and(file_get_contents($tree->path('bootstrap/providers.php')))->toBe(finProtectorRegListed($tree));

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);

    // The same run on the list as it was, with a fresh process that gives no policy for the second model.
    $tree->providers($list);

    finProtectorNewProcess($tree);

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($media, $policy, $tree->path($file)).finProtectorStateFor($video).finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Listed {$provider} bootstrap/providers.php",
            "Not in force {$videoFile} Laravel gives no policy for {$video}",
            'Laravel resolves the written policy for 1 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ]);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 2);
});

// ---- the role model -------------------------------------------------------------------------------------------------

it('registers the generated role policy like any other where registerRolePolicy() is off and the host has none', function (): void {
    $tree = HostTree::make();
    $role = finProtectorRegRoleOnDesk(false);

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $file = 'app/Policies/Vendor/LaravelPermission/RolePolicy.php';
    $policy = $tree->root.'Policies\\Vendor\\LaravelPermission\\RolePolicy';

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$role => $policy]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toHaveCount(5)
        ->and($lines[0])->toStartWith("Created {$file} ")
        ->and($lines[1])->toBe("Registered {$role} {$policy} in {$provider}")
        ->and($lines[2])->toBe("Listed {$provider} bootstrap/providers.php")
        ->and($lines[3])->toBe('Laravel resolves the written policy for 1 of 1 models.')
        ->and(file_get_contents($tree->path($provider)))->toContain(finProtectorRegCall($role, $policy))
        ->and(require $tree->path('bootstrap/providers.php'))->toContain($tree->providerClass());
});

it('writes nothing for the role model where it is on', function (): void {
    $tree = HostTree::make();
    $role = finProtectorRegRoleOnDesk(true);

    finProtectorRowsInPlace();

    $before = $tree->hash();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($role).finProtectorStateDone());

    foreach ([['--dry-run' => true], []] as $parameters) {
        [$exit, $lines] = finProtectorGenerate($parameters);

        expect($exit)->toBe(0)
            ->and($lines[0])->toBe("Skipped {$role} the shipped role policy decides (registerRolePolicy)")
            ->and(finProtectorRegHoldsNone($lines, ['Registered', 'Would register', 'Listed', 'Would list', 'Created', 'Would create']))->toBeTrue()
            ->and($tree->hash())->toBe($before);
    }

    Process::assertRanTimes(finProtectorIsFreshProcess(), 0);
});

// ---- a dry run ------------------------------------------------------------------------------------------------------

it('names in a dry run every file, call, entry and row the real run then writes, and no other', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    $post = $tree->model('Models\\Post');
    $postPolicy = $tree->root.'Policies\\PostPolicy';

    $tree->resource($post, only: ['viewAny']);

    $before = finProtectorRegFiles($tree);
    $hash = $tree->hash();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy, $post => $postPolicy]));

    [$exit, $dry] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    expect($exit)->toBe(0)
        ->and($tree->hash())->toBe($hash);

    [$exit, $real] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0);

    // The lines that name a write, with the dry run's words turned into the real run's.
    $writes = static fn (array $lines): array => array_values(preg_grep('/^(Created|Added|Replaced|Registered|Listed|Row) /', $lines) ?: []);
    $would = array_map(static fn (string $line): string => strtr($line, [
        'Would create ' => 'Created ',
        'Would add ' => 'Added ',
        'Would replace ' => 'Replaced ',
        'Would register ' => 'Registered ',
        'Would list ' => 'Listed ',
        ' would be created on ' => ' created on ',
    ]), $dry);

    // What each of those lines is about: its first word and its subject.
    $about = static fn (array $lines): array => array_map(static fn (string $line): string => implode(' ', array_slice(explode(' ', $line), 0, 2)), $lines);

    expect($writes($would))->toBe($writes($real))
        ->and(array_values(array_filter($about($writes($real)), static fn (string $line): bool => ! str_starts_with($line, 'Row '))))->toBe([
            'Created app/Policies/Vendor/Media/MediaPolicy.php',
            'Created app/Policies/PostPolicy.php',
            "Registered {$media}",
            'Listed app/Providers/ProtectorPolicyServiceProvider.php',
        ])
        // The dry run itself says of nothing that it was done.
        ->and(preg_grep('/^(Created|Added|Replaced|Registered|Listed) |^Row .*(?<! would be) created on /', $dry))->toBe([]);

    // The files: what changed in the tree is what the lines name, and nothing was removed.
    $after = finProtectorRegFiles($tree);

    expect(array_keys(array_diff_assoc($after, $before)))->toBe([
        'app/Policies/PostPolicy.php',
        'app/Policies/Vendor/Media/MediaPolicy.php',
        'app/Providers/ProtectorPolicyServiceProvider.php',
        'bootstrap/providers.php',
    ])
        ->and(array_diff_key($before, $after))->toBe([]);

    // The rows: the ones in the table are the ones the lines name.
    $rows = array_map(
        static fn (string $line): string => (string) preg_replace('/^Row (.+) created on web$/', '$1', $line),
        array_values(preg_grep('/^Row /', $real) ?: []),
    );

    $stored = app(PermissionRegistrar::class)->getPermissionClass()::query()->where('guard_name', 'web')->pluck('name')->all();

    sort($rows);
    sort($stored);

    expect($rows)->not->toBe([])
        ->and($stored)->toBe($rows);
});

it('ends a dry run with 0 and writes neither provider nor entry', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    finProtectorRowsInPlace();

    $before = $tree->hash();

    Process::fake(['*' => static fn () => Process::result('')]);

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Would create app/Policies/Vendor/Media/MediaPolicy.php 2 methods; a policy that only a panel registers is not seen from the console',
            "Would register {$media} {$policy} in {$provider}",
            "Would list {$provider} bootstrap/providers.php",
            'A run would close 1 resource that is open to every panel user.',
            'No role holds any of their permissions.',
            'Dry run: nothing was written.',
            '1 model: 1 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped.',
        ])
        ->and($tree->hash())->toBe($before)
        ->and(file_exists($tree->path($provider)))->toBeFalse();

    Process::assertNothingRan();
});

// ---- what a run that asks for more is told about the host's guess ---------------------------------------------------

/**
 * A Gate of a class of the host's own that hands every call on to
 * Laravel's: it answers as Laravel's does, and the host's policy guess
 * cannot be read from it.
 */
function finProtectorRegForeignGate(): void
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

it('says under -v on an app model\'s line that the host\'s policy guess could not be read, in a dry run and in a real run, and says it to no run that does not ask', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();
    $post = $tree->model('Models\\Post');

    $tree->resource($post, only: ['viewAny', 'view']);

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $postPolicy = $tree->root.'Policies\\PostPolicy';
    $aside = 'the host\'s policy guess could not be read';
    $console = 'a policy that only a panel registers is not seen from the console';

    // The host has a guess of its own, which finds the new policy, and a Gate of its own class around Laravel's.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => str_replace('\\Models\\', '\\Policies\\', $class).'Policy');

    finProtectorRegForeignGate();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy, $post => $postPolicy]));

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    // A run that does not ask: the whole output, with no word of the guess on a model's line. Its notice cannot count, and says so.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Would create app/Policies/Vendor/Media/MediaPolicy.php 2 methods; {$console}",
            'Would create app/Policies/PostPolicy.php 2 methods',
            "Would register {$media} {$policy} in {$provider}",
            "Would list {$provider} bootstrap/providers.php",
            'What a run would close could not be counted: the host\'s policy guess could not be read.',
            'Dry run: nothing was written.',
            '2 models: 2 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped.',
            'A run would leave open: 1 error, 0 warnings.',
        ]);

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    // The app model's line ends with it. The package's model never needs the guess, and its line says nothing of it.
    expect($exit)->toBe(0)
        ->and(array_slice($lines, 0, 2))->toBe([
            "Would create app/Policies/Vendor/Media/MediaPolicy.php 2 methods; {$console}",
            "Would create app/Policies/PostPolicy.php 2 methods; {$aside}",
        ])
        // The count has no more to look at for it: an aside is no report.
        ->and($lines[count($lines) - 2])->toBe('2 models: 2 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped.')
        ->and(end($lines))->toBe('A run would leave open: 1 error, 0 warnings.');

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and(array_slice($lines, 0, 2))->toBe([
            "Created app/Policies/Vendor/Media/MediaPolicy.php 2 methods; {$console}",
            "Created app/Policies/PostPolicy.php 2 methods; {$aside}",
        ])
        ->and(end($lines))->toBe('2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped.');
});

it('prints a real run without -v under a guess that could not be read as it prints it with no word of the guess', function (): void {
    [$tree, $media, $policy] = finProtectorRegHost();
    $post = $tree->model('Models\\Post');

    $tree->resource($post, only: ['viewAny', 'view']);

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    Gate::guessPolicyNamesUsing(static fn (string $class): string => str_replace('\\Models\\', '\\Policies\\', $class).'Policy');

    finProtectorRegForeignGate();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$media => $policy, $post => $tree->root.'Policies\\PostPolicy']));

    [$exit, $lines] = finProtectorGenerate();

    // The whole output: no line of a run that does not ask holds the aside.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/Vendor/Media/MediaPolicy.php 2 methods; a policy that only a panel registers is not seen from the console',
            'Created app/Policies/PostPolicy.php 2 methods',
            "Registered {$media} {$policy} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
            'Laravel resolves the written policy for 2 of 2 models.',
            'This run closes 2 resources that were open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ]);
});

it('says under -v on the model\'s line that the host\'s policy guess could not be asked about it, in a dry run and in a real run, and on no other line', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post, only: ['viewAny', 'view']);
    $tree->resource($order, only: ['viewAny', 'view']);

    // The host's guess answers Laravel's Gate, and throws for the first of the two models where the generator asks it by itself. Its message has two lines.
    Gate::guessPolicyNamesUsing(static function (string $class) use ($post): string {
        if ($class === $post && in_array(RegistrationPlanner::class, array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), 'class'), true)) {
            throw new RuntimeException("the tenant\n  is not set");
        }

        return str_replace('\\Models\\', '\\Policies\\', $class).'Policy';
    });

    $aside = "the host's policy guess could not be asked about {$post}: the tenant is not set";

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$post => $tree->root.'Policies\\PostPolicy', $order => $tree->root.'Policies\\OrderPolicy']));

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    // A run that does not ask: the whole output. What the guess finds for the one model is not known, so the notice cannot count.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Would create app/Policies/PostPolicy.php 2 methods',
            'Would create app/Policies/OrderPolicy.php 2 methods',
            'What a run would close could not be counted: the host\'s policy guess could not be read.',
            'Dry run: nothing was written.',
            '2 models: 2 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped.',
            'A run would leave open: 1 error, 0 warnings.',
        ]);

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true, '-v' => true]);

    // The sentence stands on the line of the model it is about, on one line, and on that line alone: the model after it was asked and answered.
    expect($exit)->toBe(0)
        ->and(array_slice($lines, 0, 2))->toBe([
            "Would create app/Policies/PostPolicy.php 2 methods; {$aside}",
            'Would create app/Policies/OrderPolicy.php 2 methods',
        ]);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/PostPolicy.php 2 methods',
            'Created app/Policies/OrderPolicy.php 2 methods',
            'Laravel resolves the written policy for 2 of 2 models.',
            'This run closes 2 resources that were open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ]);
});

it('says under -v in a real run that the host\'s policy guess could not be asked about the model', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post, only: ['viewAny', 'view']);
    $tree->resource($order, only: ['viewAny', 'view']);

    Gate::guessPolicyNamesUsing(static function (string $class) use ($post): string {
        if ($class === $post && in_array(RegistrationPlanner::class, array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), 'class'), true)) {
            throw new RuntimeException("the tenant\n  is not set");
        }

        return str_replace('\\Models\\', '\\Policies\\', $class).'Policy';
    });

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorRegInForce($tree, [$post => $tree->root.'Policies\\PostPolicy', $order => $tree->root.'Policies\\OrderPolicy']));

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and(array_slice($lines, 0, 2))->toBe([
            "Created app/Policies/PostPolicy.php 2 methods; the host's policy guess could not be asked about {$post}: the tenant is not set",
            'Created app/Policies/OrderPolicy.php 2 methods',
        ]);
});

<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\Process;

/**
 * What fin-protector:generate says after it wrote: it asks a fresh PHP
 * process what Laravel has in force, and says of each written file where
 * that is not the policy it wrote.
 *
 * The fresh process is faked by its pattern, with the lines the hidden
 * command would print, so each answer a host can give is put to the
 * command as text. The lint the writer runs stays a real process. Where a
 * test lists every line of a run, that list is the whole output.
 */

/**
 * A host with two models and no policy: a run creates both files.
 *
 * @return array{0: HostTree, 1: string, 2: string, 3: string, 4: string} the tree, the two models, and the two policy classes a run writes
 */
function finProtectorHostWithTwoToWrite(): array
{
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post);
    $tree->resource($order);

    return [$tree, $post, $order, $tree->root.'Policies\\PostPolicy', $tree->root.'Policies\\OrderPolicy'];
}

/**
 * The first two lines of every run on that host.
 *
 * @return list<string>
 */
function finProtectorTwoCreated(): array
{
    return ['Created app/Policies/PostPolicy.php 6 methods', 'Created app/Policies/OrderPolicy.php 6 methods'];
}

it('says one sentence where Laravel has every written policy in force, and names none of them', function (): void {
    finProtectorHostWithTwoToWrite();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            'Laravel resolves the written policy for 2 of 2 models.',
            'This run closes 2 resources that were open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ]);
});

it('names every written policy that is in force, with its class, for a run that asks for more', function (): void {
    [, $post, $order, $postPolicy, $orderPolicy] = finProtectorHostWithTwoToWrite();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            'Rows web nothing to create',
            'Rows counter nothing to create',
            "In force app/Policies/PostPolicy.php {$postPolicy} for {$post}",
            "In force app/Policies/OrderPolicy.php {$orderPolicy} for {$order}",
            'Laravel resolves the written policy for 2 of 2 models.',
            'This run closes 2 resources that were open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ]);
});

it('takes a policy for the written one by its class and by where its file really is, however the fresh process writes the two', function (): void {
    [$tree, $post, $order, $postPolicy, $orderPolicy] = finProtectorHostWithTwoToWrite();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($post, '\\'.strtolower($postPolicy), $tree->path('app/Models/../Policies/PostPolicy.php'), ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])
        .finProtectorStateFor($order, $orderPolicy, $tree->path('app/./Policies/OrderPolicy.php'))
        .finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            'Laravel resolves the written policy for 2 of 2 models.',
            'This run closes 2 resources that were open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ]);
});

it('says where Laravel gives no policy for a written model, counts the model to look at, and still exits 0', function (): void {
    [$tree, $post, $order] = finProtectorHostWithTwoToWrite();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace([$order => finProtectorStateFor($order)]));

    [$exit, $lines] = finProtectorGenerate();

    // An app's model, and no loader that answers from its class map alone: the line ends with the model, and gives no hint.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            "Not in force app/Policies/OrderPolicy.php Laravel gives no policy for {$order}",
            'Laravel resolves the written policy for 1 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(is_file($tree->path('app/Policies/OrderPolicy.php')))->toBeTrue();
});

it('names the policy that is in force above the one that is not, for a run that asks for more', function (): void {
    [, $post, $order, $postPolicy] = finProtectorHostWithTwoToWrite();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace([$order => finProtectorStateFor($order)]));

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            'Rows web nothing to create',
            'Rows counter nothing to create',
            "In force app/Policies/PostPolicy.php {$postPolicy} for {$post}",
            "Not in force app/Policies/OrderPolicy.php Laravel gives no policy for {$order}",
            'Laravel resolves the written policy for 1 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ]);
});

it('says which class Laravel gives where it is another one, in the order of the models and not of the answers', function (): void {
    [$tree, $post, $order] = finProtectorHostWithTwoToWrite();

    finProtectorRowsInPlace();

    // The fresh process answers for the second model first.
    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($order, 'Billing\\Policies\\OrderPolicy', '/opt/billing/src/Policies/OrderPolicy.php', ['viewAny'])
        .finProtectorStateFor($post, $tree->root.'Policies\\EveryPolicy', $tree->path('app/Policies/EveryPolicy.php'), [])
        .finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            "Not in force app/Policies/PostPolicy.php Laravel gives {$tree->root}Policies\\EveryPolicy for {$post}",
            "Not in force app/Policies/OrderPolicy.php Laravel gives Billing\\Policies\\OrderPolicy for {$order}",
            'Laravel resolves the written policy for 0 of 2 models.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 2 to look at.',
            'Still open: 2 errors, 0 warnings. Run php artisan fin-protector:check.',
        ]);
});

it('says from which file Laravel loads the class where that is not the written file: from the project root, or as it is where it lies outside', function (): void {
    [$tree, $post, $order, $postPolicy, $orderPolicy] = finProtectorHostWithTwoToWrite();

    $methods = ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'];

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($post, $postPolicy, $tree->path('modules/blog/PostPolicy.php'), $methods)
        .finProtectorStateFor($order, $orderPolicy, '/opt/billing/OrderPolicy.php', $methods)
        .finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            "Not in force app/Policies/PostPolicy.php Laravel loads {$postPolicy} from modules/blog/PostPolicy.php",
            "Not in force app/Policies/OrderPolicy.php Laravel loads {$orderPolicy} from /opt/billing/OrderPolicy.php",
            'Laravel resolves the written policy for 0 of 2 models.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 2 to look at.',
            'Still open: 2 errors, 0 warnings. Run php artisan fin-protector:check.',
        ]);
});

it('says that Laravel loads the class from no file where the fresh process names the written class and no file for it', function (): void {
    [, , $order, , $orderPolicy] = finProtectorHostWithTwoToWrite();

    finProtectorRowsInPlace();

    // The class is there for PHP and no file gave it, so the written file is not what answers.
    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace([
        $order => finProtectorStateFor($order, $orderPolicy, null, ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']),
    ]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            "Not in force app/Policies/OrderPolicy.php Laravel loads {$orderPolicy} from no file",
            'Laravel resolves the written policy for 1 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ]);
});

it('ends the line of a package\'s model with nothing once the run registers its policy, as it ends the line of an app\'s model', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $folder = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Folder');
    $album = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Album');

    $tree->resource($post);
    $tree->resource($media);
    $tree->resource($folder);
    $tree->resource($album);

    $written = 'a policy that only a panel registers is not seen from the console';
    $albumPolicy = $tree->root.'Policies\\Vendor\\Media\\AlbumPolicy';
    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    finProtectorRowsInPlace();

    // No policy for the app's model and for the first of the package's, another class for the second, the written class from another file for the third.
    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($post)
        .finProtectorStateFor($media)
        .finProtectorStateFor($folder, 'Acme\\Media\\Policies\\FolderPolicy', '/opt/acme/FolderPolicy.php', [])
        .finProtectorStateFor($album, $albumPolicy, '/opt/acme/AlbumPolicy.php', ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])
        .finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/PostPolicy.php 6 methods',
            "Created app/Policies/Vendor/Media/MediaPolicy.php 6 methods; {$written}",
            "Created app/Policies/Vendor/Media/FolderPolicy.php 6 methods; {$written}",
            "Created app/Policies/Vendor/Media/AlbumPolicy.php 6 methods; {$written}",
            // The run registers the three policies of the package's models itself, and lists its provider.
            "Registered {$media} {$tree->root}Policies\\Vendor\\Media\\MediaPolicy in {$provider}",
            "Registered {$folder} {$tree->root}Policies\\Vendor\\Media\\FolderPolicy in {$provider}",
            "Registered {$album} {$albumPolicy} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
            // So no line tells the developer to register one by hand: each ends where its reason ends.
            "Not in force app/Policies/PostPolicy.php Laravel gives no policy for {$post}",
            "Not in force app/Policies/Vendor/Media/MediaPolicy.php Laravel gives no policy for {$media}",
            "Not in force app/Policies/Vendor/Media/FolderPolicy.php Laravel gives Acme\\Media\\Policies\\FolderPolicy for {$folder}",
            "Not in force app/Policies/Vendor/Media/AlbumPolicy.php Laravel loads {$albumPolicy} from /opt/acme/AlbumPolicy.php",
            'Laravel resolves the written policy for 0 of 4 models.',
            '4 models: 4 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 4 to look at.',
            'Still open: 4 errors, 0 warnings. Run php artisan fin-protector:check.',
        ]);
});

it('ends the line with "run composer dump-autoload" where a class loader answers from its class map alone', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($post);
    $tree->resource($media);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($post).finProtectorStateFor($media).finProtectorStateDone());

    // A loader as an optimized, authoritative autoload dump registers it. It knows no class, so it answers for none.
    $authoritative = new ClassLoader($tree->path('authoritative/vendor'));
    $authoritative->setClassMapAuthoritative(true);
    $authoritative->register();

    try {
        [$exit, $lines] = finProtectorGenerate();
    } finally {
        $authoritative->unregister();
    }

    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $waits = 'the class map is authoritative: run composer dump-autoload';

    // Both models wait for the class map: the app model for its policy's class, the package's model for that and for the provider's.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Created app/Policies/PostPolicy.php 6 methods; {$waits}",
            'Created app/Policies/Vendor/Media/MediaPolicy.php 6 methods; a policy that only a panel registers is not seen from the console',
            "Registered {$media} {$tree->root}Policies\\Vendor\\Media\\MediaPolicy in {$provider}; {$waits}",
            "Listed {$provider} bootstrap/providers.php",
            "Not in force app/Policies/PostPolicy.php Laravel gives no policy for {$post}: run composer dump-autoload",
            "Not in force app/Policies/Vendor/Media/MediaPolicy.php Laravel gives no policy for {$media}: run composer dump-autoload",
            'Laravel resolves the written policy for 0 of 2 models.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 2 to look at.',
            'Still open: 2 errors, 0 warnings. Run php artisan fin-protector:check.',
        ]);
});

it('says "Does not load" with what PHP said where a written policy ends the fresh process, checks the others, and exits 1', function (): void {
    [$tree, $post, $order, $postPolicy, $orderPolicy] = finProtectorHostWithTwoToWrite();

    $message = "Declaration of {$postPolicy}::view(object \$user): bool must be compatible with {$tree->root}Policies\\BasePolicy::view(object \$user, object \$record): bool";
    $started = 0;

    finProtectorRowsInPlace();

    // The first process ends on the first model. The second is told to leave that model out, and reaches its end.
    finProtectorFreshProcess(static function () use ($tree, $post, $order, $orderPolicy, $message, &$started): string {
        $started++;

        if ($started === 1) {
            return json_encode(['asking' => $post], JSON_UNESCAPED_SLASHES)."\n"
                .json_encode(['died' => $post, 'message' => $message], JSON_UNESCAPED_SLASHES)."\n";
        }

        return finProtectorStateFor($order, $orderPolicy, $tree->path('app/Policies/OrderPolicy.php')).finProtectorStateDone();
    });

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($started)->toBe(2)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            "Does not load app/Policies/PostPolicy.php {$message}",
            'Laravel resolves the written policy for 1 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        // The file stays: the run wrote it, and the line says what is wrong with it.
        ->and(is_file($tree->path('app/Policies/PostPolicy.php')))->toBeTrue();
});

it('prints what PHP said word for word, also where a console would read it as formatting', function (): void {
    [$tree, $post, $order, , $orderPolicy] = finProtectorHostWithTwoToWrite();

    $message = 'syntax error, unexpected token "<", expecting <info>function</info> or <fg=red>const</>';
    $started = 0;

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static function () use ($tree, $post, $order, $orderPolicy, $message, &$started): string {
        $started++;

        if ($started === 1) {
            return json_encode(['asking' => $post], JSON_UNESCAPED_SLASHES)."\n"
                .json_encode(['died' => $post, 'message' => $message], JSON_UNESCAPED_SLASHES)."\n";
        }

        return finProtectorStateFor($order, $orderPolicy, $tree->path('app/Policies/OrderPolicy.php')).finProtectorStateDone();
    });

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines[2])->toBe("Does not load app/Policies/PostPolicy.php {$message}");
});

it('says "Does not load" with whatever the fresh process printed last where PHP could not say why', function (): void {
    [$tree, $post, $order, $postPolicy, $orderPolicy] = finProtectorHostWithTwoToWrite();

    $started = 0;

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static function () use ($tree, $post, $order, $orderPolicy, &$started): string {
        $started++;

        if ($started === 1) {
            // No line says what ended the process: what Laravel printed for the error is all there is.
            return json_encode(['asking' => $post], JSON_UNESCAPED_SLASHES)."\n\n   In PostPolicy.php line 7:\n\n";
        }

        return finProtectorStateFor($order, $orderPolicy, $tree->path('app/Policies/OrderPolicy.php')).finProtectorStateDone();
    });

    [$exit, $lines] = finProtectorGenerate();

    // The line's component drops a colon at the end of a column on some versions of Laravel, so the line is read up to there.
    expect($exit)->toBe(1)
        ->and($lines)->toHaveCount(8)
        ->and(array_slice($lines, 0, 2))->toBe(finProtectorTwoCreated())
        ->and($lines[2])->toStartWith('Does not load app/Policies/PostPolicy.php In PostPolicy.php line 7')
        ->and(array_slice($lines, 3))->toBe([
            'Laravel resolves the written policy for 1 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ]);
});

it('says "Not callable" with the names where Laravel cannot call a method the run just added, says nothing of a method the run did not write, and exits 1', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $keys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view', 'update', 'delete']));

    $tree->resource($order, only: ['viewAny']);

    $class = $tree->root.'Policies\\PostPolicy';
    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($class, finProtectorMethods(['viewAny' => $keys['viewAny'], 'view' => $keys['view']]), [User::class]));

    finProtectorRowsInPlace();

    // view is not callable either, and the run did not write it: only what was written is the run's to answer for.
    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace([$post => finProtectorStateFor($post, $class, $file, ['viewAny'])]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            'Added app/Policies/PostPolicy.php update, delete',
            'Created app/Policies/OrderPolicy.php 1 method',
            'Not callable app/Policies/PostPolicy.php update, delete',
            'Laravel resolves the written policy for 1 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 1 created, 1 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 2 errors, 0 warnings. Run php artisan fin-protector:check.',
        ]);

});

it('names only the written method Laravel cannot call where it can call another the run wrote', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view', 'update', 'delete']));
    $class = $tree->root.'Policies\\PostPolicy';
    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($class, finProtectorMethods(['viewAny' => $keys['viewAny'], 'view' => $keys['view']]), [User::class]));

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace([$post => finProtectorStateFor($post, $class, $file, ['viewAny', 'view', 'update'])]));

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            'Added app/Policies/PostPolicy.php update, delete',
            'Not callable app/Policies/PostPolicy.php delete',
            'Laravel resolves the written policy for 0 of 1 models.',
            '1 model: 0 created, 1 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ]);
});

it('says "Not callable" for a method a forced run replaced, and for a method of a new file', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post, only: ['viewAny', 'view']);
    $tree->resource($order, only: ['viewAny', 'view']);

    $class = $tree->root.'Policies\\PostPolicy';
    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $class,
        "    public function viewAny(User \$user): bool\n    {\n        return true; // by hand\n    }\n\n    public function view(User \$user): bool\n    {\n        return false; // by hand\n    }\n",
        [User::class],
    ));

    $orderPolicy = $tree->root.'Policies\\OrderPolicy';

    finProtectorRowsInPlace();

    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($post, $class, $file, ['viewAny'])
        .finProtectorStateFor($order, $orderPolicy, $tree->path('app/Policies/OrderPolicy.php'), ['view'])
        .finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate(['name' => ['Post', 'Order'], '--force' => true]);

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            'Replaced app/Policies/PostPolicy.php viewAny, view',
            'Created app/Policies/OrderPolicy.php 2 methods; nothing to replace',
            'Not callable app/Policies/PostPolicy.php view',
            'Not callable app/Policies/OrderPolicy.php viewAny',
            'Laravel resolves the written policy for 0 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 methods replaced in 1 file.',
            '2 models: 1 created, 0 added to, 1 replaced, 0 kept, 0 skipped. 2 to look at.',
        ]);
});

it('says in one sentence that nothing could be checked where the fresh process cannot be read, names no file, and exits 0', function (): void {
    [$tree] = finProtectorHostWithTwoToWrite();

    finProtectorRowsInPlace();

    finProtectorFreshProcess("PHP Warning: Module \"redis\" is already loaded in Unknown on line 0\n", 255, 'Could not open input file: artisan');

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    // The files are written all the same, and the count has nothing to look at: no model was named.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            'Rows web nothing to create',
            'Rows counter nothing to create',
            'The written policies could not be checked: the process ended with exit code 255 and without its closing line: PHP Warning: Module "redis" is already loaded in Unknown on line 0.',
            'What this run closes could not be counted: the process ended with exit code 255 and without its closing line: PHP Warning: Module "redis" is already loaded in Unknown on line 0.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
            'Still open: 2 errors, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(is_file($tree->path('app/Policies/PostPolicy.php')))->toBeTrue()
        ->and(is_file($tree->path('app/Policies/OrderPolicy.php')))->toBeTrue();

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('says of a written model the fresh process never answered for that it was not checked', function (): void {
    [$tree, $post, $order, $postPolicy] = finProtectorHostWithTwoToWrite();

    finProtectorRowsInPlace();

    // The process reached its end and said nothing of the second model.
    finProtectorFreshProcess(static fn (): string => finProtectorStateFor($post, $postPolicy, $tree->path('app/Policies/PostPolicy.php')).finProtectorStateDone());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            ...finProtectorTwoCreated(),
            "Not checked app/Policies/OrderPolicy.php the fresh process gave no answer for {$order}",
            'Laravel resolves the written policy for 1 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ]);
});

it('starts no process in a run that wrote nothing: a second run, and a run of reports only', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $postKeys = finProtectorKeysOf($tree, $tree->resource($post));
    $orderKeys = finProtectorKeysOf($tree, $tree->resource($order));

    // One policy as a run writes it, and one that is complete and has a method that does not name its key.
    $tree->policy('Policies\\PostPolicy', app(PolicyText::class)->newFile($tree->root.'Policies\\PostPolicy', $post, BaseUser::class, $postKeys));
    $tree->policy('Policies\\OrderPolicy', finProtectorPolicyCode($tree->root.'Policies\\OrderPolicy', finProtectorMethods([...$orderKeys, 'view' => 'order.read']), [User::class]));

    finProtectorRowsInPlace();

    // Every process is faked, so the count below would see a lint too.
    Process::fake(['*' => static fn () => Process::result('')]);

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Kept app/Policies/OrderPolicy.php view does not name {$orderKeys['view']}",
            'Nothing to generate.',
            '2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped. 1 to look at.',
            'Still open: 0 errors, 1 warning. Run php artisan fin-protector:check.',
        ])
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();

    finProtectorNewProcess($tree);

    expect(finProtectorGenerate(['-v' => true])[0])->toBe(0)
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('asks the fresh process once in a run that wrote three files', function (): void {
    $tree = HostTree::make();

    foreach (['Post', 'Order', 'Invoice'] as $name) {
        $tree->resource($tree->model('Models\\'.$name));
    }

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toContain('Laravel resolves the written policy for 3 of 3 models.');

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);

    // It is started in the project's folder.
    Process::assertRan(static fn ($process): bool => finProtectorIsFreshProcess()($process) && $process->path === $tree->path());
});

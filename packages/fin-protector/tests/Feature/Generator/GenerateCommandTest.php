<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Commands\GenerateCommand;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\WatchingOutput;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\AnnualSummary;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\RenamingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Process;

/**
 * The command a developer types, fin-protector:generate, run on a host
 * tree: what it writes, what it prints and how it exits.
 *
 * A run is read through finProtectorGenerate(), which gives the exit code
 * and the lines with their gaps closed. Where a test lists every line of a
 * run, that list is the whole output: a line that is not in it was not
 * printed.
 *
 * The fresh process a run starts after it wrote is faked by its pattern, so
 * the lint the writer runs over a changed file is a real process. A run
 * that must write nothing has every process faked, and then holds that none
 * was started. A second run in one test stands in for a new PHP process by
 * finProtectorNewProcess(): the tree's loader is renewed, as
 * HostTree::renewLoader() says, and the registry reads again.
 */

/**
 * A host with resources on both panels for three models, one of them
 * offered on both, and no policy.
 *
 * @return array{0: HostTree, 1: list<string>} the tree, and the three files a run writes, from the project root, in the order of their models
 */
function finProtectorHostWithThreeModels(): array
{
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Shop\\Order');
    $invoice = $tree->model('Models\\Invoice');

    $tree->resource($post);
    $tree->resource($order);
    $tree->resource($invoice, panel: 'counter');
    $tree->resource($post, panel: 'counter');

    return [$tree, ['app/Policies/PostPolicy.php', 'app/Policies/Shop/OrderPolicy.php', 'app/Policies/InvoicePolicy.php']];
}

/**
 * A host with one model for each way a run can end: a post with no policy,
 * an order whose policy lacks delete and deleteAny, an invoice whose policy
 * is complete, and a package's model whose policy lives in the package and
 * lacks deleteAny.
 *
 * @return array{0: HostTree, 1: string, 2: string} the tree, and the line a run prints for the package's model
 */
function finProtectorHostWithFourEndings(): array
{
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Shop\\Order');
    $invoice = $tree->model('Models\\Invoice');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($post);

    $orderKeys = finProtectorKeysOf($tree, $tree->resource($order));
    $invoiceKeys = finProtectorKeysOf($tree, $tree->resource($invoice));
    $mediaKeys = finProtectorKeysOf($tree, $tree->resource($media));

    $tree->policy('Policies\\Shop\\OrderPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\Shop\\OrderPolicy',
        finProtectorMethods(array_diff_key($orderKeys, ['delete' => true, 'deleteAny' => true])),
        [$order, User::class],
    ));

    $tree->policy('Policies\\InvoicePolicy', app(PolicyText::class)->newFile($tree->root.'Policies\\InvoicePolicy', $invoice, BaseUser::class, $invoiceKeys));

    $mediaPolicy = "Acme{$tree->id}\\Media\\Policies\\MediaPolicy";

    $tree->file('vendor/acme/media/src/Policies/MediaPolicy.php', finProtectorPolicyCode($mediaPolicy, finProtectorMethods(array_diff_key($mediaKeys, ['deleteAny' => true])), [User::class]));

    Gate::policy($media, $mediaPolicy);

    return [$tree, "Skipped {$media} policy {$mediaPolicy} is in a package (acme/media) and is not edited; it lacks deleteAny"];
}

/**
 * A host with three policies a developer changed by hand.
 *
 * The post's policy: viewAny is what a run writes already, and view, update
 * and delete are written by hand, each as the file holds it under its name
 * in the third element. The comment's policy has two methods written by
 * hand, and the order's has one.
 *
 * @return array{0: HostTree, 1: array<string, string>, 2: array<string, string>} the tree, the three files by model, and the post's three hand-written methods as the file holds them
 */
function finProtectorHostWithHandEdits(): array
{
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $comment = $tree->model('Models\\Comment');
    $order = $tree->model('Models\\Order');

    $postKeys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view', 'update', 'delete']));

    $tree->resource($comment, only: ['viewAny', 'view']);
    $tree->resource($order, only: ['viewAny']);

    $byHand = [
        // A string that a console would read as formatting, and a comparison it must not read as a tag.
        'view' => "    public function view(User \$user, Post \$post): bool\n    {\n        return \$post->exists && '<info>shown</info>' !== ''; // by hand\n    }",
        'update' => "    public function update(User \$editor, Post \$post): bool\n    {\n        if (\$post->getKey() < 1) {\n            return false;\n        }\n\n        return \$editor->can('{$postKeys['update']}');\n    }",
        'delete' => '    public function delete(User $user, Post $post): bool { return false; }',
    ];

    $files = [
        'post' => $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
            $tree->root.'Policies\\PostPolicy',
            finProtectorIndented(app(PolicyText::class)->method('viewAny', $postKeys['viewAny'], 'AuthUser', 'Post', 'post'))."\n\n"
            .$byHand['view']."\n\n    // Editors only.\n".$byHand['update']."\n\n".$byHand['delete']."\n",
            // The alias is the import an earlier run brought with viewAny.
            [$post, User::class, BaseUser::class.' as AuthUser'],
        )),
        'comment' => $tree->policy('Policies\\CommentPolicy', finProtectorPolicyCode(
            $tree->root.'Policies\\CommentPolicy',
            "    public function viewAny(User \$user): bool\n    {\n        return true; // by hand\n    }\n\n    public function view(User \$user, Comment \$comment): bool\n    {\n        return false; // by hand\n    }\n",
            [$comment, User::class],
        )),
        'order' => $tree->policy('Policies\\OrderPolicy', finProtectorPolicyCode(
            $tree->root.'Policies\\OrderPolicy',
            "    public function viewAny(User \$user): bool\n    {\n        return true; // by hand\n    }\n",
            [User::class],
        )),
    ];

    return [$tree, $files, $byHand];
}

/**
 * Every policy file under the tree's app folder, from the project root, in
 * alphabetical order.
 *
 * @return list<string>
 */
function finProtectorPolicyFiles(HostTree $tree): array
{
    $files = [];

    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree->path('app'), FilesystemIterator::SKIP_DOTS));

    /** @var SplFileInfo $item */
    foreach ($items as $item) {
        if ($item->isFile() && str_ends_with($item->getFilename(), 'Policy.php')) {
            $files[] = substr($item->getPathname(), strlen($tree->path()) + 1);
        }
    }

    sort($files);

    return $files;
}

/**
 * For a run that must start no process: every process is faked, so the
 * facade's own count afterwards covers the lint as well as the fresh
 * process.
 */
function finProtectorFakeEveryProcess(): void
{
    Process::fake(['*' => static fn () => Process::result('')]);
}

it('plans every resource model of every panel when no name is given, and writes one policy file per model', function (): void {
    [$tree, $files] = finProtectorHostWithThreeModels();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/PostPolicy.php 6 methods',
            'Created app/Policies/Shop/OrderPolicy.php 6 methods',
            'Created app/Policies/InvoicePolicy.php 6 methods',
            'Laravel resolves the written policy for 3 of 3 models.',
            'This run closes 4 resources that were open to every panel user.',
            'No role holds any of their permissions.',
            '3 models: 3 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ])
        // One file per model, and no other.
        ->and(finProtectorPolicyFiles($tree))->toBe(['app/Policies/InvoicePolicy.php', 'app/Policies/PostPolicy.php', 'app/Policies/Shop/OrderPolicy.php']);

    foreach ($files as $file) {
        expect(finProtectorLint((string) file_get_contents($tree->path($file))))->toBe('ok', $file);
    }
});

it('asks nothing: a run through the console mock, which fails on any question it was not told to expect, writes the same files', function (): void {
    [$tree] = finProtectorHostWithThreeModels();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    // No question is expected here. A confirmation, an ask() or a prompt added to the command fails this run, in a terminal and in CI alike.
    $this->artisan('fin-protector:generate')->assertExitCode(0)->run();

    expect(finProtectorPolicyFiles($tree))->toBe(['app/Policies/InvoicePolicy.php', 'app/Policies/PostPolicy.php', 'app/Policies/Shop/OrderPolicy.php']);
});

it('prints "Nothing to generate." on a second run and changes no file, and lists what it kept only for a run that asks for more', function (): void {
    [$tree] = finProtectorHostWithThreeModels();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    expect(finProtectorGenerate()[0])->toBe(0);

    $written = $tree->hash();

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Nothing to generate.',
            '3 models: 0 created, 0 added to, 0 replaced, 3 kept, 0 skipped.',
        ])
        ->and($tree->hash())->toBe($written);

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate(['-v' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Kept app/Policies/PostPolicy.php nothing to add',
            'Kept app/Policies/Shop/OrderPolicy.php nothing to add',
            'Kept app/Policies/InvoicePolicy.php nothing to add',
            'Rows web nothing to create',
            'Rows counter nothing to create',
            'Nothing to generate.',
            '3 models: 0 created, 0 added to, 0 replaced, 3 kept, 0 skipped.',
        ])
        ->and($tree->hash())->toBe($written);

    // The run that asked for more does not make the next one say more.
    finProtectorNewProcess($tree);

    expect(finProtectorGenerate()[1])->toBe(['Nothing to generate.', '3 models: 0 created, 0 added to, 0 replaced, 3 kept, 0 skipped.']);

    // Only the run that wrote asked a fresh process.
    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('is run by these tests as in a process of its own: a run that does not ask for more prints exactly its own lines, whatever verbosity an earlier run or the shell left behind', function (int $left): void {
    [, $skipped] = finProtectorHostWithFourEndings();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    // A console keeps a run's verbosity in SHELL_VERBOSITY, in three places, and a run that names none reads it there.
    $found = [getenv('SHELL_VERBOSITY'), $_ENV['SHELL_VERBOSITY'] ?? null, $_SERVER['SHELL_VERBOSITY'] ?? null];

    putenv("SHELL_VERBOSITY={$left}");

    $_ENV['SHELL_VERBOSITY'] = $left;
    $_SERVER['SHELL_VERBOSITY'] = $left;

    try {
        [$exit, $lines] = finProtectorGenerate();
    } finally {
        // The process is left as this test found it.
        putenv('SHELL_VERBOSITY'.($found[0] === false ? '' : '='.$found[0]));

        if ($found[1] === null) {
            unset($_ENV['SHELL_VERBOSITY']);
        } else {
            $_ENV['SHELL_VERBOSITY'] = $found[1];
        }

        if ($found[2] === null) {
            unset($_SERVER['SHELL_VERBOSITY']);
        } else {
            $_SERVER['SHELL_VERBOSITY'] = $found[2];
        }
    }

    // With the verbosity of -v left in place, the run would add a "Kept" line and two "In force" lines. With that of -q it would print nothing.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/PostPolicy.php 6 methods',
            'Added app/Policies/Shop/OrderPolicy.php delete, deleteAny',
            $skipped,
            'Laravel resolves the written policy for 2 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '4 models: 1 created, 1 added to, 0 replaced, 1 kept, 1 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ]);
})->with([
    'that of -v' => [1],
    'that of -q' => [-1],
]);

it('says on every later run that a written policy is not in force, counts it to look at, starts no process for it and still exits 0', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($post);
    $tree->resource($media);

    $file = 'app/Policies/Vendor/Media/MediaPolicy.php';
    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    // The run registers the policy and lists its provider. The fresh process is faked as one that still gives none.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/PostPolicy.php 6 methods',
            "Created {$file} 6 methods; a policy that only a panel registers is not seen from the console",
            "Registered {$media} {$tree->root}Policies\\Vendor\\Media\\MediaPolicy in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
            "Not in force {$file} Laravel gives no policy for {$media}",
            'Laravel resolves the written policy for 1 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ]);

    $written = $tree->hash();

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    // The second run, with no -v: the one policy Laravel does not have in force keeps its line. The call and the entry are there, and nothing loads the provider in this process.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Kept {$file} not in force: Laravel gives no policy for {$media}",
            'Nothing to generate.',
            '2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and($tree->hash())->toBe($written);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);

    // The app registers the policy, as the line says. Then nothing is left to say.
    Gate::policy($media, $tree->root.'Policies\\Vendor\\Media\\MediaPolicy');

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Nothing to generate.', '2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped.'])
        ->and($tree->hash())->toBe($written);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('closes with a count that adds up to the number of models: one created, one added to, one kept, one skipped', function (): void {
    [$tree, $skipped] = finProtectorHostWithFourEndings();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/PostPolicy.php 6 methods',
            'Added app/Policies/Shop/OrderPolicy.php delete, deleteAny',
            $skipped,
            'Laravel resolves the written policy for 2 of 2 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '4 models: 1 created, 1 added to, 0 replaced, 1 kept, 1 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(finProtectorPolicyFiles($tree))->toBe(['app/Policies/InvoicePolicy.php', 'app/Policies/PostPolicy.php', 'app/Policies/Shop/OrderPolicy.php']);
});

it('adds the methods a hand-written policy lacks as AuthUser $authUser with the import they need, names exactly those, and leaves every other byte of the file as it was', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view', 'update'], add: ['publish']));

    $source = finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        "    // Written by hand.\n"
        .finProtectorMethods(['viewAny' => $keys['viewAny'], 'view' => $keys['view']])
        ."\n    public function owns(Post \$post): bool\n    {\n        return \$post->exists;\n    }\n",
        [$model, User::class],
    );

    $file = $tree->policy('Policies\\PostPolicy', $source);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    $added = "    public function update(AuthUser \$authUser, Post \$post): bool\n    {\n        return \$authUser->can('{$keys['update']}');\n    }\n\n"
        ."    public function publish(AuthUser \$authUser, ?Post \$post = null): bool\n    {\n        return \$authUser->can('{$keys['publish']}');\n    }";
    $import = 'use '.BaseUser::class." as AuthUser;\n";

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Added app/Policies/PostPolicy.php update, publish',
            'Laravel resolves the written policy for 1 of 1 models.',
            '1 model: 0 created, 1 added to, 0 replaced, 0 kept, 0 skipped.',
        ])
        // The source with the one import the two methods need after its last import, then up to its closing brace, the two methods, the closing brace.
        ->and(file_get_contents($file))->toBe(substr(str_replace('use '.User::class.";\n", 'use '.User::class.";\n".$import, $source), 0, -3)."\n\n".$added."\n}\n")
        ->and(str_replace([$import, "\n\n".$added], '', (string) file_get_contents($file)))->toBe($source);
});

it('prints a dry run in its "Would" forms, writes no file and starts no process', function (): void {
    [$tree, $skipped] = finProtectorHostWithFourEndings();

    finProtectorRowsInPlace();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Would create app/Policies/PostPolicy.php 6 methods',
            'Would add app/Policies/Shop/OrderPolicy.php delete, deleteAny',
            $skipped,
            'A run would close 1 resource that is open to every panel user.',
            'No role holds any of their permissions.',
            'Dry run: nothing was written.',
            '4 models: 1 to create, 1 to add to, 0 to replace in, 1 kept, 1 skipped. 1 to look at.',
            'A run would leave open: 1 error, 0 warnings.',
        ])
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('exits 0 for a dry run of what a real run fails on: a policy that does not parse while methods are due', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');

    $tree->resource($model);
    $tree->policy('Policies\\PostPolicy', "<?php\n\nnamespace {$tree->root}Policies;\n\nclass PostPolicy\n{\n    public function viewAny(\$user): bool\n    {\n        return true\n    }\n}\n");

    finProtectorRowsInPlace();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toHaveCount(3)
        ->and($lines[0])->toStartWith("Skipped {$model} ")->toContain('syntax error')
        ->and($lines[1])->toBe('1 model: 0 to create, 0 to add to, 0 to replace in, 0 kept, 1 skipped. 1 to look at.')
        ->and($lines[2])->toBe('A run would leave open: 1 error, 0 warnings.')
        ->and($tree->hash())->toBe($before);

    $dry = $lines[0];

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    // The real run says the same of the model, writes nothing either, and fails.
    expect($exit)->toBe(1)
        ->and($lines)->toBe([$dry, '1 model: 0 created, 0 added to, 0 replaced, 0 kept, 1 skipped. 1 to look at.', 'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.'])
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('does not say that there is nothing to generate where a model\'s policy could not be made: it exits 0 for a dry run and 1 for the real run', function (string $case): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $policy = $tree->root.'Policies\\'.($case === 'gone' ? 'GonePolicy' : 'PostPolicy');

    $tree->resource($model);

    if ($case === 'throws') {
        $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($policy, "    public function __construct()\n    {\n        throw new \\RuntimeException('the ledger is closed');\n    }\n"));
    }

    Gate::policy($model, $policy);

    finProtectorRowsInPlace();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toHaveCount(3)
        ->and($lines[0])->toStartWith("Skipped {$model} its policy could not be made: ")->toContain($case === 'gone' ? $policy : 'the ledger is closed')
        ->and($lines[1])->toBe('1 model: 0 to create, 0 to add to, 0 to replace in, 0 kept, 1 skipped. 1 to look at.')
        ->and($lines[2])->toBe('A run would leave open: 1 error, 0 warnings.')
        ->and($tree->hash())->toBe($before);

    $dry = $lines[0];

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toBe([$dry, '1 model: 0 created, 0 added to, 0 replaced, 0 kept, 1 skipped. 1 to look at.', 'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.'])
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
})->with([
    'its class is gone' => ['gone'],
    'its constructor throws' => ['throws'],
]);

it('narrows the run to the one model a name stands for', function (string $spelling): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');
    $order = $tree->model('Models\\Order');
    $resource = $tree->resource($post);

    $tree->resource($order);

    $name = match ($spelling) {
        'the model\'s full class' => $post,
        'the model\'s short class' => 'Post',
        'the model\'s full class in lower case' => strtolower($post),
        'the model\'s short class in upper case' => 'POST',
        'forward slashes' => str_replace('\\', '/', $post),
        'a leading backslash' => '\\'.$post,
        'a leading forward slash' => '/'.str_replace('\\', '/', $post),
        'the resource\'s full class' => $resource,
        'the resource\'s short class' => 'PostResource',
        'the resource\'s full class in lower case, with forward slashes' => strtolower(str_replace('\\', '/', $resource)),
    };

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['name' => [$name]]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/Blog/PostPolicy.php 6 methods',
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ])
        ->and(finProtectorPolicyFiles($tree))->toBe(['app/Policies/Blog/PostPolicy.php']);
})->with([
    'the model\'s full class',
    'the model\'s short class',
    'the model\'s full class in lower case',
    'the model\'s short class in upper case',
    'forward slashes',
    'a leading backslash',
    'a leading forward slash',
    'the resource\'s full class',
    'the resource\'s short class',
    'the resource\'s full class in lower case, with forward slashes',
]);

it('takes several names in one run, and writes for those models alone', function (): void {
    [$tree] = finProtectorHostWithThreeModels();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['name' => ['invoice', 'ORDER']]);

    // The lines stand in the order of the models, not of the names.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/Shop/OrderPolicy.php 6 methods',
            'Created app/Policies/InvoicePolicy.php 6 methods',
            'Laravel resolves the written policy for 2 of 2 models.',
            'This run closes 2 resources that were open to every panel user.',
            'No role holds any of their permissions.',
            '2 models: 2 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ])
        ->and(finProtectorPolicyFiles($tree))->toBe(['app/Policies/InvoicePolicy.php', 'app/Policies/Shop/OrderPolicy.php']);
});

it('stops with 2 before anything is written where a name matches nothing, and says which name', function (): void {
    [$tree] = finProtectorHostWithThreeModels();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    [$exit, $lines, $printed] = finProtectorGenerate(['name' => ['Nope']]);

    expect($exit)->toBe(2)
        ->and($printed)->toContain('No model or resource is named Nope.')
        ->and($lines)->toHaveCount(1)
        ->and($tree->hash())->toBe($before);

    // A name is printed as it was typed, also where a console would read it as formatting.
    [$exit, , $printed] = finProtectorGenerate(['name' => ['<comment>Post</comment>']]);

    expect($exit)->toBe(2)
        ->and($printed)->toContain('No model or resource is named <comment>Post</comment>.')
        ->and($tree->hash())->toBe($before);

    // A name that fits, beside two that do not: nothing is written for the one that fits either, and each wrong name is said.
    [$exit, $lines, $printed] = finProtectorGenerate(['name' => ['Post', 'Nope', 'Missing\\Thing']]);

    expect($exit)->toBe(2)
        ->and($printed)->toContain('No model or resource is named Nope.')
        ->and($printed)->toContain('No model or resource is named Missing\\Thing.')
        ->and($lines)->toHaveCount(2)
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('stops with 2 where a short name fits more than one model, lists them, and takes the full name of either', function (): void {
    $tree = HostTree::make();
    $flat = $tree->model('Models\\Post');
    $blog = $tree->model('Models\\Blog\\Post');

    $tree->resource($flat);
    $tree->resource($blog);

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $before = $tree->hash();

    foreach (['post', 'PostResource'] as $name) {
        [$exit, $lines, $printed] = finProtectorGenerate(['name' => [$name]]);

        expect($exit)->toBe(2, $name)
            ->and($printed)->toContain("{$name} names more than one model:")
            // The sentence, and one line for each of the two models.
            ->and($lines)->toHaveCount(3)
            ->and(array_values(array_filter($lines, static fn (string $line): bool => str_ends_with($line, ' '.$flat))))->toHaveCount(1)
            ->and(array_values(array_filter($lines, static fn (string $line): bool => str_ends_with($line, ' '.$blog))))->toHaveCount(1)
            ->and($tree->hash())->toBe($before);
    }

    Process::assertNothingRan();

    [$exit, $lines] = finProtectorGenerate(['name' => [$blog]]);

    expect($exit)->toBe(0)
        ->and($lines[0])->toBe('Created app/Policies/Blog/PostPolicy.php 6 methods')
        ->and(finProtectorPolicyFiles($tree))->toBe(['app/Policies/Blog/PostPolicy.php']);
});

it('takes two resources of one model, named together or by the short name they share, for that one model', function (array $names): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post, only: ['viewAny', 'view']);
    $tree->resource($post, only: ['viewAny', 'delete'], panel: 'counter', as: 'Archive\\PostResource');
    $tree->resource($order);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['name' => array_map(static fn (string $name): string => str_replace('{root}', $tree->root, $name), $names)]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Created app/Policies/PostPolicy.php 3 methods',
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 2 resources that were open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped.',
        ])
        ->and(finProtectorPolicyFiles($tree))->toBe(['app/Policies/PostPolicy.php']);
})->with([
    'both resources by their full class' => [['{root}Filament\\Resources\\PostResource', '{root}Filament\\Resources\\Archive\\PostResource']],
    'the short name both resources have' => [['PostResource']],
    'the model and one of its resources' => [['Post', '{root}Filament\\Resources\\Archive\\PostResource']],
]);

it('takes a page\'s name for no model', function (): void {
    [$tree] = finProtectorHostWithThreeModels();

    Filament::getPanel('desk')->pages([AnnualSummary::class]);

    app(PermissionRegistry::class)->forget();

    // The page is one of the registry's entities. It is no resource, so it has no policy to write.
    expect(finProtectorEntry(AnnualSummary::class, 'desk'))->not->toBeNull();

    finProtectorNewProcess($tree);
    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    foreach (['AnnualSummary', AnnualSummary::class] as $name) {
        [$exit, , $printed] = finProtectorGenerate(['name' => [$name]]);

        expect($exit)->toBe(2, $name)
            ->and($printed)->toContain("No model or resource is named {$name}.")
            ->and($tree->hash())->toBe($before);
    }

    Process::assertNothingRan();
});

it('lets a resource whose model class does not exist be named by its own class, says what is wrong with it, and exits 1', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);

    $ghost = $tree->resource($tree->root.'Models\\Ghost');

    finProtectorRowsInPlace();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    foreach (['GhostResource', $ghost] as $name) {
        [$exit, $lines] = finProtectorGenerate(['name' => [$name]]);

        expect($exit)->toBe(1, $name)
            ->and($lines)->toBe([
                "Skipped {$ghost} its model class does not exist",
                'Nothing to generate.',
                '1 model: 0 created, 0 added to, 0 replaced, 0 kept, 1 skipped. 1 to look at.',
            ])
            ->and($tree->hash())->toBe($before);

        finProtectorNewProcess($tree);
    }

    // The model's own name stands for nothing: there is no such class.
    [$exit, , $printed] = finProtectorGenerate(['name' => ['Ghost']]);

    expect($exit)->toBe(2)
        ->and($printed)->toContain('No model or resource is named Ghost.')
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('refuses --force with no name: it exits 2 and writes nothing', function (): void {
    [$tree] = finProtectorHostWithHandEdits();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    [$exit, $lines, $printed] = finProtectorGenerate(['--force' => true]);

    expect($exit)->toBe(2)
        ->and($printed)->toContain('--force needs the name of a model or a resource.')
        ->and($lines)->toHaveCount(1)
        ->and($tree->hash())->toBe($before);

    // Not in a dry run either.
    [$exit, $lines, $printed] = finProtectorGenerate(['--force' => true, '--dry-run' => true]);

    expect($exit)->toBe(2)
        ->and($printed)->toContain('--force needs the name of a model or a resource.')
        ->and($lines)->toHaveCount(1)
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('replaces the methods of the named model only under --force, lists the file with the names it changed, and shows no old text', function (): void {
    [$tree, $files] = finProtectorHostWithHandEdits();

    $comment = (string) file_get_contents($files['comment']);
    $order = (string) file_get_contents($files['order']);
    $before = $tree->hash();

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    // The name alone replaces nothing: a method that is there is never due without --force.
    [$exit, $lines] = finProtectorGenerate(['name' => ['Post']]);

    expect($exit)->toBe(0)
        ->and($lines)->toHaveCount(3)
        ->and($lines[0])->toStartWith('Kept app/Policies/PostPolicy.php ')
        ->and($lines[1])->toBe('Nothing to generate.')
        ->and($tree->hash())->toBe($before);

    finProtectorNewProcess($tree);

    [$exit, $lines, $printed] = finProtectorGenerate(['name' => ['Post'], '--force' => true]);

    // viewAny already is what a run writes: it is not named and not counted.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Replaced app/Policies/PostPolicy.php view, update, delete',
            'Laravel resolves the written policy for 1 of 1 models.',
            '3 methods replaced in 1 file.',
            '1 model: 0 created, 0 added to, 1 replaced, 0 kept, 0 skipped.',
        ])
        ->and($printed)->not->toContain('by hand')
        ->and($printed)->not->toContain('as it stands')
        ->and($printed)->not->toContain('return false')
        ->and(file_get_contents($files['comment']))->toBe($comment)
        ->and(file_get_contents($files['order']))->toBe($order)
        ->and(file_get_contents($files['post']))->not->toContain('by hand')
        // What stood above a replaced method stays.
        ->and(file_get_contents($files['post']))->toContain("    // Editors only.\n    public function update(AuthUser \$authUser, Post \$post): bool")
        ->and(finProtectorLint((string) file_get_contents($files['post'])))->toBe('ok');

    $replaced = $tree->hash();

    finProtectorNewProcess($tree);

    [$exit, $lines] = finProtectorGenerate(['name' => ['Post'], '--force' => true]);

    // The same run again changes nothing, and says why.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Kept app/Policies/PostPolicy.php its methods are the generated ones already',
            'Nothing to generate.',
            '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped. 1 to look at.',
        ])
        ->and($tree->hash())->toBe($replaced);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('replaces in the files of two named models in one forced run, and leaves a third model\'s policy untouched', function (): void {
    [$tree, $files] = finProtectorHostWithHandEdits();

    $order = (string) file_get_contents($files['order']);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['name' => ['Post', 'Comment'], '--force' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Replaced app/Policies/PostPolicy.php view, update, delete',
            'Replaced app/Policies/CommentPolicy.php viewAny, view',
            'Laravel resolves the written policy for 2 of 2 models.',
            '5 methods replaced in 2 files.',
            '2 models: 0 created, 0 added to, 2 replaced, 0 kept, 0 skipped.',
        ])
        ->and(file_get_contents($files['post']))->not->toContain('by hand')
        ->and(file_get_contents($files['comment']))->not->toContain('by hand')
        ->and(file_get_contents($files['order']))->toBe($order);
});

it('shows under --force --dry-run each method it would replace as it stands in the file, four blanks in, and writes nothing', function (): void {
    [$tree, , $byHand] = finProtectorHostWithHandEdits();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    [$exit, $lines, $printed] = finProtectorGenerate(['name' => ['Post'], '--force' => true, '--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines[0])->toBe('Would replace app/Policies/PostPolicy.php view, update, delete')
        ->and(array_slice($lines, -2))->toBe([
            'Dry run: nothing was written.',
            '1 model: 0 to create, 0 to add to, 1 to replace in, 0 kept, 0 skipped.',
        ])
        // The method that already is the generated one is neither named nor shown, and what stands above a method is not the method's.
        ->and($printed)->not->toContain('viewAny, as it stands')
        ->and($printed)->not->toContain('public function viewAny(')
        ->and($printed)->not->toContain('Editors only')
        ->and($tree->hash())->toBe($before);

    // Each method under its name, word for word from the file, every line four blanks further in than the name.
    foreach ($byHand as $name => $method) {
        expect(preg_match('/^( *)'.$name.', as it stands:$/m', $printed, $heading))->toBe(1, $name);

        $block = $heading[0]."\n".implode("\n", array_map(static fn (string $line): string => $heading[1].'    '.$line, explode("\n", $method)))."\n";

        expect($printed)->toContain($block);
    }

    // The three stand under the model's line in the order they would be replaced.
    expect(array_values(array_filter($lines, static fn (string $line): bool => str_ends_with($line, ', as it stands:'))))->toBe(['view, as it stands:', 'update, as it stands:', 'delete, as it stands:']);

    Process::assertNothingRan();
});

it('replaces what it can and exits 1 where a forced method overrides its parent\'s: the line says which method and why', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'update']));
    $base = $tree->root.'Policies\\BasePolicy';

    $tree->policy('Policies\\BasePolicy', finProtectorPolicyCode($base, "    public function update(User \$user, Post \$post): bool\n    {\n        return false;\n    }\n", [$model, User::class]));

    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        "    public function viewAny(User \$user): bool\n    {\n        return true; // by hand\n    }\n\n"
        ."    public function update(User \$user, Post \$post): bool\n    {\n        return \$post->exists && \$user->can('{$keys['update']}');\n    }\n",
        [$model, User::class],
        'extends BasePolicy',
    ));

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate(['name' => ['Post'], '--force' => true]);

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            "Replaced app/Policies/PostPolicy.php viewAny; update overrides {$base}::update and is not replaced",
            'Laravel resolves the written policy for 1 of 1 models.',
            '1 method replaced in 1 file.',
            '1 model: 0 created, 0 added to, 1 replaced, 0 kept, 0 skipped. 1 to look at.',
        ])
        ->and(file_get_contents($file))->toContain("return \$post->exists && \$user->can('{$keys['update']}');")
        ->and(file_get_contents($file))->not->toContain('by hand');
});

it('reports what it never changes on the model\'s line and exits 0: a method that does not name its key, a method for no ability, a package\'s policy that lacks a method', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $postKeys = finProtectorKeysOf($tree, $tree->resource($post));
    $orderKeys = finProtectorKeysOf($tree, $tree->resource($order));
    $mediaKeys = finProtectorKeysOf($tree, $tree->resource($media));

    // view asks for another key than its own.
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods([...$postKeys, 'view' => 'post.read']), [User::class]));

    // archive asks for the key of an ability the resource does not declare any more.
    $tree->policy('Policies\\OrderPolicy', finProtectorPolicyCode($tree->root.'Policies\\OrderPolicy', finProtectorMethods([...$orderKeys, 'archive' => substr($orderKeys['view'], 0, -4).'archive']), [User::class]));

    $mediaPolicy = "Acme{$tree->id}\\Media\\Policies\\MediaPolicy";

    $tree->file('vendor/acme/media/src/Policies/MediaPolicy.php', finProtectorPolicyCode($mediaPolicy, finProtectorMethods(array_diff_key($mediaKeys, ['deleteAny' => true])), [User::class]));

    Gate::policy($media, $mediaPolicy);

    finProtectorRowsInPlace();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Kept app/Policies/PostPolicy.php view does not name {$postKeys['view']}",
            'Kept app/Policies/OrderPolicy.php archive is for an ability no resource declares',
            "Skipped {$media} policy {$mediaPolicy} is in a package (acme/media) and is not edited; it lacks deleteAny",
            'Nothing to generate.',
            '3 models: 0 created, 0 added to, 0 replaced, 2 kept, 1 skipped. 3 to look at.',
            'Still open: 1 error, 1 warning. Run php artisan fin-protector:check.',
        ])
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('names a resource that declares no ability and has no policy without -v, counts it as one to look at, and exits 0', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $resource = $tree->root.'Filament\\Resources\\PostResource';

    // The attribute takes every default ability away and adds none: the resource declares no ability.
    $tree->policy($resource, "<?php\n\nnamespace {$tree->root}Filament\\Resources;\n\n"
        ."use Filament\\Resources\\Resource;\nuse FinityLabs\\FinProtector\\Attributes\\Permissions;\n\n"
        ."#[Permissions(except: ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])]\n"
        ."class PostResource extends Resource\n{\n    protected static ?string \$model = \\{$post}::class;\n}\n");

    Filament::getPanel('desk')->resources([$resource]);
    app(PermissionRegistry::class)->forget();

    expect(finProtectorEntry($resource, 'desk')?->entity->abilities)->toBe([])
        ->and(Gate::getPolicyFor($post))->toBeNull();

    finProtectorNewProcess($tree);
    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate();

    $line = "Skipped {$post} no ability is declared, so no policy is written and the resource stays open";
    $count = '1 model: 0 created, 0 added to, 0 replaced, 0 kept, 1 skipped. 1 to look at.';

    // The model's line is printed to a run that asks for no more, above the two closing lines.
    expect($exit)->toBe(0)
        ->and(array_values(array_intersect($lines, [$line, 'Nothing to generate.', $count])))->toBe([$line, 'Nothing to generate.', $count])
        ->and($lines[count($lines) - 2])->toEndWith(' 1 to look at.')
        ->and(end($lines))->toBe('Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.')
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('writes no file in production: each write that is due is a "Missing" line, and the run exits 1', function (): void {
    [$tree, $skipped] = finProtectorHostWithFourEndings();

    finProtectorRowsInPlace();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    $this->app['env'] = 'production';

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            'Missing app/Policies/PostPolicy.php not created in production: 6 methods',
            'Missing app/Policies/Shop/OrderPolicy.php not added in production: delete, deleteAny',
            $skipped,
            'Production: no file was written.',
            '4 models: 2 missing, 1 kept, 1 skipped. 1 to look at.',
            'Still open: 4 errors, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and($tree->hash())->toBe($before);

    finProtectorNewProcess($tree);

    // A dry run in production is a dry run like any other.
    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            'Would create app/Policies/PostPolicy.php 6 methods',
            'Would add app/Policies/Shop/OrderPolicy.php delete, deleteAny',
            $skipped,
            'A run would close 1 resource that is open to every panel user.',
            'No role holds any of their permissions.',
            'Dry run: nothing was written.',
            '4 models: 1 to create, 1 to add to, 0 to replace in, 1 kept, 1 skipped. 1 to look at.',
            'A run would leave open: 1 error, 0 warnings.',
        ])
        ->and($tree->hash())->toBe($before);

    finProtectorNewProcess($tree);

    // --force changes nothing about it.
    [$exit, $lines] = finProtectorGenerate(['name' => ['Post', 'Order'], '--force' => true]);

    expect($exit)->toBe(1)
        ->and($lines[0])->toStartWith('Missing app/Policies/PostPolicy.php not created in production: 6 methods')
        ->and($lines[1])->toStartWith('Missing app/Policies/Shop/OrderPolicy.php not ')
        ->and($lines)->toContain('Production: no file was written.')
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('exits 0 in production where no write is due, and 1 where something is refused', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($post));

    $tree->policy('Policies\\PostPolicy', app(PolicyText::class)->newFile($tree->root.'Policies\\PostPolicy', $post, BaseUser::class, $keys));

    finProtectorRowsInPlace();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    $this->app['env'] = 'production';

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toBe(['Nothing to generate.', '1 model: 0 missing, 1 kept, 0 skipped.'])
        ->and($tree->hash())->toBe($before);

    // A resource with no model class: nothing can be written for it anywhere, and the run says so with 1.
    $ghost = $tree->resource($tree->root.'Models\\Ghost');

    finProtectorNewProcess($tree);

    finProtectorRowsInPlace();

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            "Skipped {$ghost} its model class does not exist",
            'Nothing to generate.',
            '2 models: 0 missing, 1 kept, 1 skipped. 1 to look at.',
            'Still open: 0 errors, 1 warning. Run php artisan fin-protector:check.',
        ])
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('does nothing when the app prohibits it: it exits 1, reads nothing and writes nothing, and runs again once the app allows it', function (): void {
    [$tree] = finProtectorHostWithThreeModels();

    // A host's own discovery that counts how often it is asked: the registry reads through it.
    config()->set('fin-protector.resolvers.discovery', RenamingDiscovery::class);

    app(PermissionRegistry::class)->forget();

    RenamingDiscovery::$runs = 0;

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $before = $tree->hash();

    GenerateCommand::prohibit();

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($tree->hash())->toBe($before)
        ->and(RenamingDiscovery::$runs)->toBe(0)
        // Laravel's own warning is all there is: no model's line, no closing line.
        ->and(array_values(array_filter($lines, static fn (string $line): bool => preg_match('/^(Created|Added|Replaced|Kept|Skipped|Missing|Would|Looks moved|Nothing|\d+ models?:)/', $line) === 1)))->toBe([]);

    // With names and options it is refused the same way, before any of them is read.
    expect(finProtectorGenerate(['name' => ['Nope'], '--force' => true])[0])->toBe(1)
        ->and(finProtectorGenerate(['--force' => true])[0])->toBe(1)
        ->and(finProtectorGenerate(['--dry-run' => true])[0])->toBe(1)
        ->and($tree->hash())->toBe($before)
        ->and(RenamingDiscovery::$runs)->toBe(0);

    Process::assertNothingRan();

    GenerateCommand::prohibit(false);

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(0)
        ->and($lines)->toContain('3 models: 3 created, 0 added to, 0 replaced, 0 kept, 0 skipped.')
        ->and(RenamingDiscovery::$runs)->toBe(1);
});

it('exits 1 where a policy file cannot be written, says why on the model\'s line, and asks no fresh process about nothing', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $keys = finProtectorKeysOf($tree, $tree->resource($model, only: ['viewAny', 'view']));

    $source = finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => $keys['viewAny']]), [$model, User::class]);
    $file = $tree->policy('Policies\\PostPolicy', $source);

    chmod($file, 0444);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    // A write was due and was not made: the run does not say that there was nothing to generate.
    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            "Skipped {$model} not written: the file is not writable",
            '1 model: 0 created, 0 added to, 0 replaced, 0 kept, 1 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(file_get_contents($file))->toBe($source);

    Process::assertNothingRan();
})->skip(fn (): bool => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root writes to a read-only file');

it('exits 1 where two models would write one file, and writes for neither', function (): void {
    $tree = HostTree::make();
    $one = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $other = $tree->packageModel('other/media', "Other{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($one);
    $tree->resource($other);

    finProtectorRowsInPlace();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    [$exit, $lines] = finProtectorGenerate();

    // Each line keeps what the planner noted of a package's model with no policy.
    $noted = 'a policy that only a panel registers is not seen from the console';

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            "Skipped {$one} 2 models would write app/Policies/Vendor/Media/MediaPolicy.php; {$noted}",
            "Skipped {$other} 2 models would write app/Policies/Vendor/Media/MediaPolicy.php; {$noted}",
            'Nothing to generate.',
            '2 models: 0 created, 0 added to, 0 replaced, 0 kept, 2 skipped. 2 to look at.',
            'Still open: 8 errors, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
});

it('writes the other methods and exits 1 where two resources give one ability two keys', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');

    $tree->resource($model, only: ['viewAny', 'view'], add: ['publish'], keys: ['publish' => 'desk.publish']);
    $tree->resource($model, only: ['viewAny', 'view'], add: ['publish'], panel: 'counter', as: 'Archive\\PostResource', keys: ['publish' => 'counter.publish']);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        ->and($lines)->toBe([
            'Created app/Policies/PostPolicy.php 2 methods; publish has two keys (desk.publish, counter.publish): no method',
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 2 resources that were open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(file_get_contents($tree->path('app/Policies/PostPolicy.php')))->toContain('public function view(')->not->toContain('publish');
});

it('exits 1, leaves the file alone and registers it as it is where a policy at the target is not in force, extends a class and lacks a declared method in its own text', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $resource = $tree->resource($model);

    // The host replaced Laravel's guess, so the policy at the target is on disk and not in force.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $keys = finProtectorKeysOf($tree, $resource);
    $class = $tree->root.'Policies\\PostPolicy';
    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';

    $base = $tree->policy('Policies\\BasePolicy', finProtectorPolicyCode($tree->root.'Policies\\BasePolicy', finProtectorMethods(['delete' => $keys['delete']]), [User::class]));
    $file = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($class, finProtectorMethods(array_diff_key($keys, ['delete' => true])), [$model, User::class], 'extends BasePolicy'));

    finProtectorRowsInPlace();

    // The fresh process alone is faked: the lint of the written provider is a real process.
    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    $before = [(string) file_get_contents($base), (string) file_get_contents($file)];

    [$exit, $lines] = finProtectorGenerate();

    expect($exit)->toBe(1)
        // The run registers the policy, so the refusal's line does not also say that it is not in force.
        ->and($lines)->toBe([
            "Skipped {$model} {$class} is not in force and extends a class or uses a trait, so what it inherits cannot be read: nothing is added",
            "Registered {$model} {$class} in {$provider}",
            "Listed {$provider} bootstrap/providers.php",
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 0 created, 0 added to, 0 replaced, 0 kept, 1 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and([(string) file_get_contents($base), (string) file_get_contents($file)])->toBe($before)
        ->and(file_get_contents($tree->path($provider)))->toContain("\\{$model}::class")->toContain("\\{$class}::class")
        ->and(in_array($tree->providerClass(), (array) require $tree->path('bootstrap/providers.php'), true))->toBeTrue()
        // The run wrote no policy file.
        ->and(finProtectorPolicyFiles($tree))->toBe(['app/Policies/BasePolicy.php', 'app/Policies/PostPolicy.php']);

    Process::assertRanTimes(finProtectorIsFreshProcess(), 1);
});

it('leaves a file alone that changed after the plan was made, says so, still writes the others, and exits 1', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $postKeys = finProtectorKeysOf($tree, $tree->resource($post, only: ['viewAny', 'view']));
    $orderKeys = finProtectorKeysOf($tree, $tree->resource($order, only: ['viewAny', 'view']));

    $postFile = $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => $postKeys['viewAny']]), [$post, User::class]));
    $orderSource = finProtectorPolicyCode($tree->root.'Policies\\OrderPolicy', finProtectorMethods(['viewAny' => $orderKeys['viewAny']]), [$order, User::class]);
    $orderFile = $tree->policy('Policies\\OrderPolicy', $orderSource);

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    // When the first model's line is printed its file is written, and the second model's is not yet. Someone saves the second file just then.
    $saved = 0;

    $output = new WatchingOutput(static function (string $text) use ($orderFile, &$saved): void {
        if (str_contains($text, 'Added') && str_contains($text, 'app/Policies/PostPolicy.php')) {
            file_put_contents($orderFile, "\n// saved by hand, in the middle of the run\n", FILE_APPEND);

            $saved++;
        }
    });

    [$exit, $lines] = finProtectorGenerate([], $output);

    expect($exit)->toBe(1)
        ->and($saved)->toBe(1)
        ->and($lines)->toBe([
            'Added app/Policies/PostPolicy.php view',
            "Skipped {$order} not written: app/Policies/OrderPolicy.php changed since the plan was made",
            'Laravel resolves the written policy for 1 of 1 models.',
            '2 models: 0 created, 1 added to, 0 replaced, 0 kept, 1 skipped. 1 to look at.',
            'Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.',
        ])
        ->and(file_get_contents($postFile))->toContain('public function view(')
        ->and(file_get_contents($orderFile))->toBe($orderSource."\n// saved by hand, in the middle of the run\n");
});

it('names a model that looks moved on a line of its own, printed before the model\'s new policy is written', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');

    $tree->resource($model);

    // The policy the model had at its old place. Laravel does not find it any more.
    $old = $tree->policy('Policies\\News\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\News\\PostPolicy', finProtectorMethods(['viewAny' => 'old.viewAny']), [User::class]));
    $rules = (string) file_get_contents($old);
    $target = $tree->path('app/Policies/Blog/PostPolicy.php');

    finProtectorRowsInPlace();

    finProtectorFreshProcess(finProtectorPoliciesAtTheirPlace());

    // For every piece of text, the moment it is written: is the new policy on disk?
    $seen = [];

    $output = new WatchingOutput(static function (string $text) use ($target, &$seen): void {
        clearstatcache(true, $target);

        $seen[] = [$text, is_file($target)];
    });

    [$exit, $lines] = finProtectorGenerate([], $output);

    $onDiskAt = static fn (string $words): array => array_values(array_map(
        static fn (array $piece): bool => $piece[1],
        array_filter($seen, static fn (array $piece): bool => str_contains($piece[0], $words)),
    ));

    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Looks moved {$model} app/Policies/News/PostPolicy.php looks like this model's policy from before a move",
            'Created app/Policies/Blog/PostPolicy.php 6 methods',
            'Laravel resolves the written policy for 1 of 1 models.',
            'This run closes 1 resource that was open to every panel user.',
            'No role holds any of their permissions.',
            '1 model: 1 created, 0 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.',
        ])
        // Warned first, written then.
        ->and($onDiskAt('Looks moved'))->toBe([false])
        ->and($onDiskAt('Created'))->toBe([true])
        ->and(is_file($target))->toBeTrue()
        ->and(file_get_contents($old))->toBe($rules);
});

it('prints the "Looks moved" line above the model\'s line in a run that writes nothing too', function (string $mode, array $parameters, string $line, string $closing, string $count): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');

    $tree->resource($model);
    $tree->policy('Policies\\News\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\News\\PostPolicy', finProtectorMethods(['viewAny' => 'old.viewAny']), [User::class]));

    finProtectorRowsInPlace();

    finProtectorFakeEveryProcess();

    $before = $tree->hash();

    if ($mode === 'production') {
        $this->app['env'] = 'production';
    }

    [$exit, $lines] = finProtectorGenerate($parameters);

    expect($exit)->toBe($mode === 'production' ? 1 : 0)
        ->and($lines)->toBe([
            "Looks moved {$model} app/Policies/News/PostPolicy.php looks like this model's policy from before a move",
            $line,
            // A dry run says what a run that writes would close. In production nothing is written, so nothing closes.
            ...($mode === 'production' ? [] : ['A run would close 1 resource that is open to every panel user.', 'No role holds any of their permissions.']),
            $closing,
            $count,
            // Production writes no policy, so the model still has none.
            ...($mode === 'production' ? ['Still open: 1 error, 0 warnings. Run php artisan fin-protector:check.'] : []),
        ])
        ->and($tree->hash())->toBe($before);

    Process::assertNothingRan();
})->with([
    'a dry run' => ['dry-run', ['--dry-run' => true], 'Would create app/Policies/Blog/PostPolicy.php 6 methods', 'Dry run: nothing was written.', '1 model: 1 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped. 1 to look at.'],
    'production' => ['production', [], 'Missing app/Policies/Blog/PostPolicy.php not created in production: 6 methods', 'Production: no file was written.', '1 model: 1 missing, 0 kept, 0 skipped. 1 to look at.'],
]);

it('is registered under its name, is not hidden, and describes itself in one sentence', function (): void {
    $commands = Artisan::all();

    expect($commands)->toHaveKey('fin-protector:generate');

    $command = $commands['fin-protector:generate'];

    expect($command)->toBeInstanceOf(GenerateCommand::class)
        ->and($command->isHidden())->toBeFalse()
        // One sentence in English: it starts with a capital letter, and has no line break and no second sentence in it.
        ->and($command->getDescription())->toMatch('/^[A-Z][a-z]+( [^\s.!?]+)+$/')
        ->and(array_keys($command->getDefinition()->getArguments()))->toBe(['name'])
        ->and($command->getDefinition()->getArgument('name')->isArray())->toBeTrue()
        ->and($command->getDefinition()->getArgument('name')->isRequired())->toBeFalse()
        ->and($command->getDefinition()->hasOption('dry-run'))->toBeTrue()
        ->and($command->getDefinition()->hasOption('force'))->toBeTrue()
        ->and($command->getDefinition()->getOption('dry-run')->acceptValue())->toBeFalse()
        ->and($command->getDefinition()->getOption('force')->acceptValue())->toBeFalse()
        ->and($command->getDefinition()->getArgument('name')->getDescription())->not->toBe('')
        ->and($command->getDefinition()->getOption('dry-run')->getDescription())->not->toBe('')
        ->and($command->getDefinition()->getOption('force')->getDescription())->not->toBe('');
});

it('names the registration and the rows in its description', function (): void {
    expect(Artisan::all()['fin-protector:generate']->getDescription())
        ->toMatch('/^[A-Z][a-z]+( [^\s.!?]+)+$/')
        ->toContain('policy')
        ->toContain('register')
        ->toContain('rows');
});

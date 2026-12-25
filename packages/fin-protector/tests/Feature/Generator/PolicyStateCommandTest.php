<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\RenamingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\ThrowingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Scale\SyntheticDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\Console\Output\StreamOutput;

/**
 * The hidden command a fresh process runs: one JSON object per line, for
 * each resource model what Laravel has in force, and a closing line.
 *
 * It says which model it is about to ask before it asks, because a policy
 * that does not load ends the process there and then.
 */

/**
 * What the command printed, one decoded line each. Every line has to be a
 * JSON object: the reader takes nothing else.
 *
 * @return list<array<string, mixed>>
 */
function finProtectorStateLines(string $output): array
{
    $lines = [];

    foreach (explode("\n", rtrim($output, "\n")) as $line) {
        $decoded = json_decode($line, true);

        expect($line)->toStartWith('{')
            ->and($decoded)->toBeArray();

        $lines[] = $decoded;
    }

    return $lines;
}

/**
 * A policy file that notes, the moment PHP loads it, what the command had
 * written by then.
 */
function finProtectorNotingPolicy(HostTree $tree, string $name, string $body): string
{
    $code = finProtectorPolicyCode($tree->root.'Policies\\'.$name, $body, [User::class]);
    $note = "\$GLOBALS['finProtectorStateSeen']['{$name}'] = stream_get_contents(\$GLOBALS['finProtectorStateStream'], -1, 0);";

    expect(substr_count($code, "\nclass {$name}\n"))->toBe(1);

    return $tree->policy('Policies\\'.$name, str_replace("\nclass {$name}\n", "\n{$note}\n\nclass {$name}\n", $code));
}

afterEach(function (): void {
    unset($GLOBALS['finProtectorStateSeen'], $GLOBALS['finProtectorStateStream']);
});

it('prints one JSON object per line: for each model that it asks, then what Laravel has in force, and a closing line', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Shop\\Order');

    $tree->resource($post);
    $tree->resource($order);

    // The post's policy is registered by hand, at a place no guess reaches. The order has none.
    $class = $tree->root.'Access\\PostRules';
    $file = $tree->policy('Access\\PostRules', finProtectorPolicyCode($class, finProtectorMethods(['viewAny' => 'post.viewAny', 'view' => 'post.view', 'create' => 'post.create']), [User::class]));

    Gate::policy($post, $class);

    $before = $tree->hash();

    expect(Artisan::call('fin-protector:policy-state'))->toBe(0);

    $output = Artisan::output();

    expect(finProtectorStateLines($output))->toBe([
        ['asking' => $post],
        ['model' => $post, 'policy' => $class, 'file' => $file, 'callable' => ['viewAny', 'view', 'create']],
        ['asking' => $order],
        ['model' => $order, 'policy' => null, 'file' => null, 'callable' => []],
        ['done' => true],
    ])
        ->and($output)->toEndWith("{\"done\":true}\n")
        // It reads only.
        ->and($tree->hash())->toBe($before);
});

it('lists as callable the methods Laravel could call, and leaves out one that is not public and one the policy does not have', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post, add: ['mark-paid']);

    $class = $tree->root.'Policies\\PostPolicy';

    // update is private, delete and deleteAny are not there, and helper is for no ability.
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $class,
        finProtectorMethods(['viewAny' => 'post.viewAny', 'view' => 'post.view', 'create' => 'post.create', 'markPaid' => 'post.mark-paid', 'helper' => 'post.helper'])
        ."\n".finProtectorMethods(['update' => 'post.update'], visibility: 'private'),
        [User::class],
    ));

    expect(Artisan::call('fin-protector:policy-state'))->toBe(0);

    $lines = finProtectorStateLines(Artisan::output());

    expect($lines[1]['policy'])->toBe($class)
        ->and($lines[1]['callable'])->toBe(['viewAny', 'view', 'create', 'markPaid']);
});

it('leaves out the models it is told to leave out, by any spelling of their class', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Shop\\Order');
    $invoice = $tree->model('Models\\Shop\\Invoice');

    $tree->resource($post);
    $tree->resource($order);
    $tree->resource($invoice);

    expect(Artisan::call('fin-protector:policy-state', ['--except' => ['\\'.strtoupper($order), $invoice]]))->toBe(0);

    expect(finProtectorStateLines(Artisan::output()))->toBe([
        ['asking' => $post],
        ['model' => $post, 'policy' => null, 'file' => null, 'callable' => []],
        ['done' => true],
    ]);
});

it('is registered, and hidden from the list of commands', function (): void {
    $commands = Artisan::all();

    expect($commands)->toHaveKey('fin-protector:policy-state')
        ->and($commands['fin-protector:policy-state']->isHidden())->toBeTrue();
});

it('asks for the same models as the planner plans, in the same order', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Shop\\Order');
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($post);
    $tree->resource($media);
    $tree->resource($tree->root.'Models\\Ghost');
    $tree->resource($order, panel: 'counter');
    $tree->resource($post, panel: 'counter', as: 'Archive\\PostResource');

    Artisan::call('fin-protector:policy-state');

    $asked = array_values(array_filter(array_map(static fn (array $line): ?string => $line['asking'] ?? null, finProtectorStateLines(Artisan::output()))));

    expect($asked)->toBe([$post, $media, $order])
        ->and($asked)->toBe(array_keys(app(PolicyPlanner::class)->models()));
});

it('asks for no model of a resource on a panel that is not registered, as the planner plans none', function (): void {
    // This discovery puts every resource on the panels admin and staff. The generator's tests register desk and counter.
    SyntheticDiscovery::$permissions = 30;
    config()->set('fin-protector.resolvers.discovery', SyntheticDiscovery::class);

    try {
        expect(app(SyntheticDiscovery::class)->discover()->entities)->not->toBe([])
            ->and(Artisan::call('fin-protector:policy-state'))->toBe(0)
            ->and(finProtectorStateLines(Artisan::output()))->toBe([['done' => true]])
            ->and(app(PolicyPlanner::class)->models())->toBe([]);
    } finally {
        SyntheticDiscovery::$permissions = 500;
    }
});

it('lists its models from the discovery class the config names, which it asks once', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');

    $tree->resource($post);

    config()->set('fin-protector.resolvers.discovery', RenamingDiscovery::class);
    RenamingDiscovery::$runs = 0;

    expect(Artisan::call('fin-protector:policy-state'))->toBe(0)
        ->and(RenamingDiscovery::$runs)->toBe(1)
        ->and(finProtectorStateLines(Artisan::output())[0])->toBe(['asking' => $post]);
});

it('lists what the package\'s own discovery finds where the host\'s discovery class throws, as the planner does', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Shop\\Order');

    $tree->resource($post);
    $tree->resource($order);

    config()->set('fin-protector.resolvers.discovery', ThrowingDiscovery::class);

    expect(Artisan::call('fin-protector:policy-state'))->toBe(0);

    $asked = array_values(array_filter(array_map(static fn (array $line): ?string => $line['asking'] ?? null, finProtectorStateLines(Artisan::output()))));

    expect($asked)->toBe([$post, $order])
        ->and($asked)->toBe(array_keys(app(PolicyPlanner::class)->models()));
});

it('says which model it asks before PHP loads that model\'s policy, and loads no policy before its first line', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post);
    $tree->resource($order);

    $stream = fopen('php://memory', 'w+');

    $GLOBALS['finProtectorStateStream'] = $stream;
    $GLOBALS['finProtectorStateSeen'] = [];

    // Written before anything has asked Laravel for a policy: the command is the first to load them.
    finProtectorNotingPolicy($tree, 'PostPolicy', finProtectorMethods(['viewAny' => 'post.viewAny']));
    finProtectorNotingPolicy($tree, 'OrderPolicy', finProtectorMethods(['viewAny' => 'order.viewAny']));

    expect(Artisan::call('fin-protector:policy-state', [], new StreamOutput($stream)))->toBe(0);

    $seen = $GLOBALS['finProtectorStateSeen'];

    // A policy that ended the process while it loaded would leave exactly these lines behind: the last one names its model.
    expect(array_keys($seen))->toBe(['PostPolicy', 'OrderPolicy'])
        ->and(finProtectorStateLines($seen['PostPolicy']))->toBe([['asking' => $post]])
        ->and(finProtectorStateLines($seen['OrderPolicy']))->toHaveCount(3)
        ->and(finProtectorStateLines($seen['OrderPolicy'])[1]['model'])->toBe($post)
        ->and(finProtectorStateLines($seen['OrderPolicy'])[2])->toBe(['asking' => $order])
        ->and(finProtectorStateLines((string) stream_get_contents($stream, -1, 0)))->toHaveCount(5);
});

it('never loads the policy of a model it is told to leave out', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post);
    $tree->resource($order);

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', finProtectorMethods(['viewAny' => 'post.viewAny']), [User::class]));
    $tree->policy('Policies\\OrderPolicy', finProtectorPolicyCode($tree->root.'Policies\\OrderPolicy', finProtectorMethods(['viewAny' => 'order.viewAny']), [User::class]));

    expect(Artisan::call('fin-protector:policy-state', ['--except' => [$order]]))->toBe(0);

    // The reader leaves out a model whose policy ended the process. Asking it again in any way would end the next one too.
    expect(array_column(finProtectorStateLines(Artisan::output()), 'model'))->toBe([$post])
        ->and(class_exists($tree->root.'Policies\\PostPolicy', false))->toBeTrue()
        ->and(class_exists($tree->root.'Policies\\OrderPolicy', false))->toBeFalse();
});

it('ends with what was thrown where a policy cannot be made, after it said which model and what PHP said', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');

    $tree->resource($post);
    $tree->resource($order);

    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        "    public function __construct()\n    {\n        throw new \\RuntimeException('no rules today');\n    }\n",
    ));

    expect(fn () => Artisan::call('fin-protector:policy-state'))->toThrow(RuntimeException::class, 'no rules today');

    expect(finProtectorStateLines(Artisan::output()))->toBe([
        ['asking' => $post],
        ['died' => $post, 'message' => 'no rules today'],
    ]);
});

it('runs in a fresh PHP process and ends with its closing line (this proves the process, not that it sees a host\'s models)', function (): void {
    // Testbench's command line copies these two into its skeleton and takes them away again, but not where the command it is given does not exist. An .env left there turns every later test red.
    $own = array_filter(
        [base_path('.env'), base_path('bootstrap/cache/testbench.yaml.backup')],
        static fn (string $file): bool => ! is_file($file),
    );

    try {
        $process = \Orchestra\Testbench\remote('fin-protector:policy-state --no-ansi');
        $process->run();
    } finally {
        foreach ($own as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    $lines = array_values(array_filter(array_map('trim', explode("\n", $process->getOutput())), static fn (string $line): bool => $line !== ''));

    expect($process->getExitCode())->toBe(0)
        ->and($lines)->not->toBe([])
        ->and($lines[count($lines) - 1])->toBe('{"done":true}');
});

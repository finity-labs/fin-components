<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Generator\ProviderCall;
use FinityLabs\FinProtector\Generator\ProviderCalls;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The Gate::policy() calls of the provider the generator writes, read as
 * text: what each names, whether the policy class is there, and which class
 * the Gate's own map holds for the model. The provider of a test is never
 * loaded: what its boot() would register, the test registers itself.
 */

/**
 * The generator's provider with these lines in boot(). Returns the file's
 * path.
 *
 * @param  list<string>  $statements
 * @param  list<string>  $imports
 */
function finProtectorCallsProvider(HostTree $tree, array $statements, array $imports = []): string
{
    $uses = implode('', array_map(static fn (string $import): string => "use {$import};\n", ['Illuminate\\Support\\Facades\\Gate', 'Illuminate\\Support\\ServiceProvider', ...$imports]));

    return $tree->provider("<?php\n\nnamespace {$tree->root}Providers;\n\n{$uses}\nclass ProtectorPolicyServiceProvider extends ServiceProvider\n{\n    public function boot(): void\n    {\n"
        .implode('', array_map(static fn (string $statement): string => "        {$statement}\n", $statements))
        ."    }\n}\n");
}

/**
 * A policy of the app with the body given. $name is the class below the
 * root namespace. Returns the class.
 */
function finProtectorCallsPolicy(HostTree $tree, string $name, string $body = ''): string
{
    $tree->policy($name, finProtectorPolicyCode($tree->root.$name, $body));

    return $tree->root.$name;
}

/**
 * The call as the generator writes it.
 */
function finProtectorCallsLine(string $model, string $policy): string
{
    return "Gate::policy(\\{$model}::class, \\{$policy}::class);";
}

/**
 * What the reading gives, with the proof that it changed no file.
 *
 * @return list<ProviderCall>
 */
function finProtectorCallsRead(HostTree $tree): array
{
    $before = $tree->hash();
    $calls = app(ProviderCalls::class)->read();

    expect($tree->hash())->toBe($before);

    return $calls;
}

it('reads each call in the order written, however its classes are written, with no leading backslash and with the provider\'s file', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $order = $tree->model('Models\\Order');
    $page = $tree->model('Models\\Page');
    $postPolicy = finProtectorCallsPolicy($tree, 'Rules\\PostRules');
    $orderPolicy = finProtectorCallsPolicy($tree, 'Rules\\OrderRules');
    $pagePolicy = finProtectorCallsPolicy($tree, 'Rules\\PageRules');

    $file = finProtectorCallsProvider($tree, [
        'Gate::policy(Post::class, PostRules::class);',
        'Gate::policy('.var_export($order, true).', '.var_export($orderPolicy, true).');',
        "\\Illuminate\\Support\\Facades\\Gate::policy(\\{$page}::class, \\{$pagePolicy}::class);",
    ], [$post, $postPolicy]);

    $calls = finProtectorCallsRead($tree);

    expect($calls)->toHaveCount(3)
        ->and($calls)->each->toBeInstanceOf(ProviderCall::class)
        ->and(array_map(static fn (ProviderCall $call): array => [$call->model, $call->policy, $call->file], $calls))->toBe([
            [$post, $postPolicy, $file],
            [$order, $orderPolicy, $file],
            [$page, $pagePolicy, $file],
        ]);
});

it('says of a call that stands that it is neither gone nor outranked, in whatever case the Gate holds the policy', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $policy = finProtectorCallsPolicy($tree, 'Rules\\PostRules');

    finProtectorCallsProvider($tree, [finProtectorCallsLine($post, $policy)]);

    foreach ([$policy, '\\'.strtoupper($policy)] as $held) {
        Gate::policy($post, $held);

        [$call] = finProtectorCallsRead($tree);

        expect($call->policyExists)->toBeTrue()
            ->and($call->held)->toBe(ltrim($held, '\\'))
            ->and($call->gone())->toBeFalse()
            ->and($call->outranked())->toBeFalse($held);
    }
});

it('says of a call whose policy class does not exist that it is gone and not outranked, also where the Gate holds another class', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $gone = $tree->root.'Policies\\Vendor\\Media\\PostPolicy';
    $other = finProtectorCallsPolicy($tree, 'Rules\\PostRules');

    finProtectorCallsProvider($tree, [finProtectorCallsLine($post, $gone)]);

    foreach ([$gone, $other] as $held) {
        Gate::policy($post, $held);

        [$call] = finProtectorCallsRead($tree);

        expect($call->policyExists)->toBeFalse()
            ->and($call->held)->toBe($held)
            ->and($call->gone())->toBeTrue()
            ->and($call->outranked())->toBeFalse($held);
    }
});

it('says of a call that another registration outranks which class the Gate holds', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $policy = finProtectorCallsPolicy($tree, 'Policies\\PostPolicy');
    $other = finProtectorCallsPolicy($tree, 'Rules\\PostRules');

    finProtectorCallsProvider($tree, [finProtectorCallsLine($post, $policy)]);
    Gate::policy($post, $policy);
    Gate::policy($post, $other);

    [$call] = finProtectorCallsRead($tree);

    expect($call->policyExists)->toBeTrue()
        ->and($call->held)->toBe($other)
        ->and($call->gone())->toBeFalse()
        ->and($call->outranked())->toBeTrue();
});

it('says of two calls for one model that the first is outranked and the second stands', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $first = finProtectorCallsPolicy($tree, 'Rules\\FirstRules');
    $second = finProtectorCallsPolicy($tree, 'Rules\\SecondRules');

    finProtectorCallsProvider($tree, [finProtectorCallsLine($post, $first), finProtectorCallsLine($post, $second)]);
    Gate::policy($post, $first);
    Gate::policy($post, $second);

    $calls = finProtectorCallsRead($tree);

    expect(array_map(static fn (ProviderCall $call): array => [$call->policy, $call->held, $call->gone(), $call->outranked()], $calls))->toBe([
        [$first, $second, false, true],
        [$second, $second, false, false],
    ]);
});

it('says of a call whose provider is not loaded that nothing is held for the model, and that it is neither gone nor outranked', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $policy = finProtectorCallsPolicy($tree, 'Rules\\PostRules');

    finProtectorCallsProvider($tree, [finProtectorCallsLine($post, $policy)]);

    [$call] = finProtectorCallsRead($tree);

    expect($call->policyExists)->toBeTrue()
        ->and($call->held)->toBeNull()
        ->and($call->gone())->toBeFalse()
        ->and($call->outranked())->toBeFalse();
});

it('looks the model up under the name as the call writes it, as the Gate does, and under no other spelling', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $written = $tree->root.'Models\\POST';
    $policy = finProtectorCallsPolicy($tree, 'Rules\\PostRules');
    $other = finProtectorCallsPolicy($tree, 'Rules\\OtherRules');

    finProtectorCallsProvider($tree, [finProtectorCallsLine($written, $policy)]);
    Gate::policy($post, $other);

    [$call] = finProtectorCallsRead($tree);

    expect($call->model)->toBe($written)
        ->and($call->held)->toBeNull()
        ->and($call->outranked())->toBeFalse();

    Gate::policy($written, $policy);

    [$call] = finProtectorCallsRead($tree);

    expect($call->held)->toBe($policy)
        ->and($call->outranked())->toBeFalse();
});

it('finds what the Gate holds under the name with a leading backslash, and gives the class of a policy held as an object', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $page = $tree->model('Models\\Page');
    $policy = finProtectorCallsPolicy($tree, 'Rules\\PostRules');
    $held = new class {};

    finProtectorCallsProvider($tree, [finProtectorCallsLine($post, $policy), finProtectorCallsLine($page, $policy)]);
    Gate::policy('\\'.$post, $policy);
    Gate::policy($page, $held);

    $calls = finProtectorCallsRead($tree);

    expect($calls[0]->held)->toBe($policy)
        ->and($calls[1]->held)->toBe($held::class)
        ->and($calls[1]->outranked())->toBeTrue();
});

it('passes over a call that does not name two classes and a call of another method, and reads the calls beside them', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $page = $tree->model('Models\\Page');
    $policy = finProtectorCallsPolicy($tree, 'Rules\\PostRules');

    finProtectorCallsProvider($tree, [
        finProtectorCallsLine($post, $policy),
        "Gate::policy(\$model, \\{$policy}::class);",
        "Gate::policy(\\{$post}::class);",
        "Gate::define('publish', \\{$policy}::class);",
        finProtectorCallsLine($page, $policy),
    ]);

    expect(array_map(static fn (ProviderCall $call): string => $call->model, finProtectorCallsRead($tree)))->toBe([$post, $page]);
});

it('gives an empty list and throws nothing where no call can be read', function (Closure $given): void {
    $tree = HostTree::make();
    $given($tree);

    expect(finProtectorCallsRead($tree))->toBe([]);
})->with([
    'no provider file' => [static fn (HostTree $tree): null => null],
    'a file that does not parse' => [static fn (HostTree $tree): string => $tree->provider("<?php\n\nnamespace {$tree->root}Providers;\n\nclass ProtectorPolicyServiceProvider {\n")],
    'a file that holds no such class' => [static fn (HostTree $tree): string => $tree->provider("<?php\n\nnamespace {$tree->root}Providers;\n\nuse Illuminate\\Support\\Facades\\Gate;\n\nclass OtherProvider\n{\n    public function boot(): void\n    {\n        Gate::policy(\\App\\Post::class, \\App\\PostPolicy::class);\n    }\n}\n")],
    'an app whose namespace is not known' => [static function (HostTree $tree): void {
        finProtectorCallsProvider($tree, ['Gate::policy(\\App\\Post::class, \\App\\PostPolicy::class);']);
        app()->instance(HostLayout::class, new HostLayout($tree->path(), $tree->path('app'), null, [$tree->path('vendor')]));
    }],
]);

it('takes a policy whose file does not parse for one that is there: it is written and cannot be loaded', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $tree->policy('Rules\\PostRules', "<?php\n\nnamespace {$tree->root}Rules;\n\nclass PostRules {\n");

    finProtectorCallsProvider($tree, [finProtectorCallsLine($post, $tree->root.'Rules\\PostRules')]);

    [$call] = finProtectorCallsRead($tree);

    expect($call->policyExists)->toBeTrue()
        ->and($call->gone())->toBeFalse()
        ->and($call->held)->toBeNull();
});

it('makes no policy and sends no statement', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $policy = finProtectorCallsPolicy($tree, 'Rules\\PostRules', "    public static int \$made = 0;\n\n    public function __construct()\n    {\n        self::\$made++;\n    }\n");

    finProtectorCallsProvider($tree, [finProtectorCallsLine($post, $policy)]);
    Gate::policy($post, $policy);

    $sent = [];
    DB::listen(static function (QueryExecuted $query) use (&$sent): void {
        $sent[] = $query->sql;
    });

    $calls = finProtectorCallsRead($tree);

    expect($calls)->toHaveCount(1)
        ->and($calls[0]->held)->toBe($policy)
        ->and((new ReflectionProperty($policy, 'made'))->getValue())->toBe(0)
        ->and($sent)->toBe([]);

    // The counter counts: the Gate makes the policy when it is asked for it.
    Gate::getPolicyFor($post);

    expect((new ReflectionProperty($policy, 'made'))->getValue())->toBe(1);
});

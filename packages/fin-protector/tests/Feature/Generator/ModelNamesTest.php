<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Generator\ModelNames;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;

/**
 * The names a model can be asked for by, and the one a line prints: a name
 * the generator's command takes for that one model.
 */

/**
 * A host whose models have every kind of name: Order's short name is its
 * alone, two models are called Post, Media is an app model and a package's,
 * Invoice's short name is a resource's of Order too, and no resource shows
 * Draft.
 *
 * @return array{0: HostTree, 1: array<string, string>}
 */
function finProtectorNamesHost(): array
{
    $tree = HostTree::make();

    $models = [
        'order' => $tree->model('Models\\Order'),
        'blog' => $tree->model('Models\\Blog\\Post'),
        'news' => $tree->model('Models\\News\\Post'),
        'media' => $tree->model('Models\\Media'),
        'package' => $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media'),
        'invoice' => $tree->model('Models\\Invoice'),
    ];

    foreach ($models as $model) {
        $tree->resource($model, only: ['viewAny']);
    }

    $tree->resource($models['order'], only: ['viewAny'], as: 'Archive\\Invoice');

    $models['draft'] = $tree->model('Models\\Draft');

    return [$tree, $models];
}

function finProtectorNamesShortest(string $model): string
{
    return (new ModelNames)->shortest($model, app(PermissionRegistry::class));
}

it('gives the short name of a model whose short name is its alone', function (): void {
    [, $models] = finProtectorNamesHost();

    expect(finProtectorNamesShortest($models['order']))->toBe('Order')
        ->and(finProtectorNamesShortest('\\'.$models['order']))->toBe('Order');
});

it('gives the full class name of each of two models of one short name', function (): void {
    [, $models] = finProtectorNamesHost();

    foreach (['blog', 'news', 'media', 'package'] as $name) {
        expect(finProtectorNamesShortest($models[$name]))->toBe($models[$name]);
    }

    expect(finProtectorNamesShortest('\\'.$models['blog']))->toBe($models['blog']);
});

it('gives the full class name of a model whose short name is another model\'s resource\'s too', function (): void {
    [, $models] = finProtectorNamesHost();

    expect(finProtectorNamesShortest($models['invoice']))->toBe($models['invoice']);
});

it('gives the full class name of a model no resource shows, also where its short name stands for another model', function (): void {
    [$tree, $models] = finProtectorNamesHost();
    $elsewhere = $tree->model('Models\\Shop\\Order');

    expect(finProtectorNamesShortest($models['draft']))->toBe($models['draft'])
        ->and(finProtectorNamesShortest($elsewhere))->toBe($elsewhere);
});

it('gives a name the generator\'s command takes for that model alone', function (): void {
    [$tree, $models] = finProtectorNamesHost();

    finProtectorRowsInPlace();
    finProtectorNewProcess($tree);

    $files = [
        'order' => 'app/Policies/OrderPolicy.php',
        'blog' => 'app/Policies/Blog/PostPolicy.php',
        'news' => 'app/Policies/News/PostPolicy.php',
        'media' => 'app/Policies/MediaPolicy.php',
        'package' => 'app/Policies/Vendor/Media/MediaPolicy.php',
        'invoice' => 'app/Policies/InvoicePolicy.php',
    ];

    foreach ($files as $name => $file) {
        [$exit, $lines] = finProtectorGenerate(['name' => [finProtectorNamesShortest($models[$name])], '--dry-run' => true]);

        $named = array_values(array_filter($files, static fn (string $other): bool => array_filter($lines, static fn (string $line): bool => str_contains($line, ' '.$other.' ')) !== []));

        expect($exit)->toBe(0, $name)
            ->and($named)->toBe([$file]);
    }

    // The command takes no name for a model that no resource shows.
    expect(finProtectorGenerate(['name' => [finProtectorNamesShortest($models['draft'])], '--dry-run' => true])[0])->toBe(2);
});

it('compares a name with backslashes, without a leading one, without blanks around it, in lower case', function (string $typed, string $spelled): void {
    expect(ModelNames::spelled($typed))->toBe($spelled);
})->with([
    'forward slashes' => ['App/Models/Post', 'app\\models\\post'],
    'a leading backslash' => ['\\App\\Models\\Post', 'app\\models\\post'],
    'a leading forward slash' => ['/App/Models/Post', 'app\\models\\post'],
    'blanks around it' => ["  Post\t", 'post'],
    'capitals' => ['POST', 'post'],
]);

it('knows a model by its own two names and by the two of each of its resources', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $first = $tree->resource($post, only: ['viewAny']);
    $second = $tree->resource($post, only: ['viewAny'], as: 'Archive\\OldPostResource');

    expect((new ModelNames)->known(app(PermissionRegistry::class)))->toEqualCanonicalizing([
        strtolower($post) => [$post => true],
        'post' => [$post => true],
        strtolower($first) => [$post => true],
        'postresource' => [$post => true],
        strtolower($second) => [$post => true],
        'oldpostresource' => [$post => true],
    ])
        ->and(array_keys((new ModelNames)->known(app(PermissionRegistry::class))))->toBe([strtolower($post), 'post', strtolower($first), 'postresource', strtolower($second), 'oldpostresource']);
});

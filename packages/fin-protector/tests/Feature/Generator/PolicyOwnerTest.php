<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\PolicyOwnership;
use FinityLabs\FinProtector\Generator\PolicyOwner;
use FinityLabs\FinProtector\Generator\PolicyTarget;
use FinityLabs\FinProtector\Generator\PolicyTargets;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use Illuminate\Support\Facades\Gate;

/**
 * Whose policy the Gate gives for a model: none, the model's own, the old
 * policy of a moved model that still answers, a namesake's, a parent's, one
 * that is shared, or one that no rule can place. And the file a moved model
 * left behind.
 *
 * Where a row is about what Laravel's guess gives, the policy handed to the
 * owner is the one the real Gate gives, so the test stands on Laravel and on
 * no copy of its rule. A test writes every file before it asks the Gate: the
 * tree's loader remembers a class it did not find.
 */

/**
 * A policy class with an empty body, as a file's text.
 */
function finProtectorOwnerPolicyCode(string $class): string
{
    $cut = (int) strrpos($class, '\\');

    return "<?php\n\nnamespace ".substr($class, 0, $cut).";\n\nclass ".substr($class, $cut + 1)."\n{\n}\n";
}

/**
 * A policy a developer keeps in the app folder, with an empty body. $name is
 * the class below the root namespace. Returns the class.
 */
function finProtectorOwnerPolicy(HostTree $tree, string $name): string
{
    $tree->policy($name, finProtectorOwnerPolicyCode($tree->root.$name));

    return $tree->root.$name;
}

/**
 * The class Laravel's Gate gives for a model, or null: what the planner
 * hands to the owner.
 */
function finProtectorOwnerInForce(string $model): ?string
{
    $policy = Gate::getPolicyFor($model);

    return is_object($policy) ? $policy::class : null;
}

/**
 * The ownership of a policy for a model, with the model's own target.
 */
function finProtectorOwnerOf(string $model, ?string $policy): string
{
    return app(PolicyOwner::class)->of($model, $policy, app(PolicyTargets::class)->for($model))->value;
}

/**
 * What the Gate gives for each model, and each model's target, as the
 * planner hands them to among().
 *
 * @param  list<string>  $models
 *
 * @return array{0: array<string, string|null>, 1: array<string, PolicyTarget>}
 */
function finProtectorOwnerAsked(array $models): array
{
    $policies = [];
    $targets = [];

    foreach ($models as $model) {
        $policies[$model] = finProtectorOwnerInForce($model);
        $targets[$model] = app(PolicyTargets::class)->for($model);
    }

    return [$policies, $targets];
}

/**
 * @param  array<string, PolicyOwnership>  $ownerships
 *
 * @return array<string, string>
 */
function finProtectorOwnerValues(array $ownerships): array
{
    return array_map(static fn (PolicyOwnership $ownership): string => $ownership->value, $ownerships);
}

it('has seven ownerships, in this order, each with a value of its own', function (): void {
    expect(array_map(static fn (PolicyOwnership $case): array => [$case->name, $case->value], PolicyOwnership::cases()))->toBe([
        ['None', 'none'],
        ['Own', 'own'],
        ['StillAnswering', 'still-answering'],
        ['Namesake', 'namesake'],
        ['Parent', 'parent'],
        ['Shared', 'shared'],
        ['Unplaced', 'unplaced'],
    ]);
});

it('says None where the Gate gives nothing', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');

    expect(finProtectorOwnerInForce($post))->toBeNull()
        ->and(finProtectorOwnerOf($post, finProtectorOwnerInForce($post)))->toBe('none')
        ->and(app(PolicyOwner::class)->of($post, null, new PolicyTarget(null, null, null, 'the model\'s file does not follow its namespace')))->toBe(PolicyOwnership::None);
});

it('says Own for a policy registered for the model alone, at a place no guess reaches', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $rules = finProtectorOwnerPolicy($tree, 'Rules\\PostRules');

    Gate::policy($post, $rules);

    expect(finProtectorOwnerInForce($post))->toBe($rules)
        ->and(finProtectorOwnerOf($post, $rules))->toBe('own')
        // Also where no target could be worked out for the model.
        ->and(app(PolicyOwner::class)->of($post, $rules, new PolicyTarget(null, null, null, 'the model\'s file does not follow its namespace')))->toBe(PolicyOwnership::Own);
});

it('says Shared for a policy registered for two models, for each of them', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $page = $tree->model('Models\\Page');
    $rules = finProtectorOwnerPolicy($tree, 'Rules\\ContentRules');

    Gate::policy($post, $rules);
    Gate::policy($page, $rules);

    expect(finProtectorOwnerInForce($post))->toBe($rules)
        ->and(finProtectorOwnerInForce($page))->toBe($rules)
        ->and(finProtectorOwnerOf($post, $rules))->toBe('shared')
        ->and(finProtectorOwnerOf($page, $rules))->toBe('shared');
});

it('says Shared for the model\'s own target once that class is registered for a second model too', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $page = $tree->model('Models\\Page');
    $policy = finProtectorOwnerPolicy($tree, 'Policies\\PostPolicy');

    Gate::policy($post, $policy);
    Gate::policy($page, $policy);

    expect(app(PolicyTargets::class)->for($post)->class)->toBe($policy)
        ->and(finProtectorOwnerOf($post, finProtectorOwnerInForce($post)))->toBe('shared');
});

it('says Parent for a subclass that the Gate answers with the policy registered for its parent', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $draft = $tree->model('Models\\Special\\Draft', extends: $post);
    $rules = finProtectorOwnerPolicy($tree, 'Rules\\PostRules');

    Gate::policy($post, $rules);

    expect(finProtectorOwnerInForce($draft))->toBe($rules)
        ->and(finProtectorOwnerOf($draft, finProtectorOwnerInForce($draft)))->toBe('parent')
        ->and(finProtectorOwnerOf($post, finProtectorOwnerInForce($post)))->toBe('own');
});

it('says Namesake for a policy registered for another model that is no parent, which the flat fallback gives for a model in a folder', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');
    $article = $tree->model('Models\\Article');
    $flat = finProtectorOwnerPolicy($tree, 'Policies\\PostPolicy');

    // No model the flat policy is named for exists: the registration alone says whose it is.
    Gate::policy($article, $flat);

    expect(class_exists($tree->root.'Models\\Post'))->toBeFalse()
        ->and(finProtectorOwnerInForce($post))->toBe($flat)
        ->and(finProtectorOwnerOf($post, finProtectorOwnerInForce($post)))->toBe('namesake')
        ->and(finProtectorOwnerOf($article, finProtectorOwnerInForce($article)))->toBe('own');
});

it('says Own for the policy the model\'s own attribute names, and Parent for a subclass that does not carry it', function (): void {
    $tree = HostTree::make();
    $rules = $tree->root.'Rules\\TagRules';

    $tagged = $tree->model('Models\\Tagged', usePolicy: $rules);
    $child = $tree->model('Models\\TaggedChild', extends: $tagged);
    $grandchild = $tree->model('Models\\TaggedGrandchild', extends: $child);
    $plain = $tree->model('Models\\Plain');

    // The attribute written with its argument's name, below another attribute.
    $tree->policy('Models\\Marked', "<?php\n\nnamespace ".$tree->root."Models;\n\n#[\\AllowDynamicProperties]\n#[\\Illuminate\\Database\\Eloquent\\Attributes\\UsePolicy(class: \\{$rules}::class)]\nclass Marked extends \\Illuminate\\Database\\Eloquent\\Model\n{\n}\n");

    // The class is handed in by hand, so this holds on a Laravel whose Gate does not read the attribute.
    expect(finProtectorOwnerOf($tagged, $rules))->toBe('own')
        ->and(finProtectorOwnerOf($child, $rules))->toBe('parent')
        ->and(finProtectorOwnerOf($grandchild, $rules))->toBe('parent')
        ->and(finProtectorOwnerOf($plain, $rules))->toBe('unplaced')
        ->and(finProtectorOwnerOf('\\'.$tagged, '\\'.$rules))->toBe('own')
        ->and(finProtectorOwnerOf($tree->root.'Models\\Marked', $rules))->toBe('own');
});

it('lets an attribute that names another class decide nothing', function (): void {
    $tree = HostTree::make();
    $rules = $tree->root.'Rules\\TagRules';
    $other = $tree->root.'Rules\\OtherRules';

    $tagged = $tree->model('Models\\Tagged', usePolicy: $rules);
    $own = $tree->model('Models\\TaggedOwn', extends: $tagged, usePolicy: $other);

    expect(finProtectorOwnerOf($tagged, $other))->toBe('unplaced')
        // The subclass carries an attribute of its own, so its parent's attribute is not what answers for it.
        ->and(finProtectorOwnerOf($own, $rules))->toBe('unplaced')
        ->and(finProtectorOwnerOf($own, $other))->toBe('own');
});

it('says Own for the target itself, found by the guess', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');
    $policy = finProtectorOwnerPolicy($tree, 'Policies\\Blog\\PostPolicy');

    expect(finProtectorOwnerInForce($post))->toBe($policy)
        ->and(app(PolicyTargets::class)->for($post)->class)->toBe($policy)
        ->and(finProtectorOwnerOf($post, finProtectorOwnerInForce($post)))->toBe('own');
});

it('says Own for a package model\'s target in the app, without regard to case or a leading backslash', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme-like/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $target = app(PolicyTargets::class)->for($media);

    expect($target->class)->toBe($tree->root.'Policies\\Vendor\\Media\\MediaPolicy')
        ->and(app(PolicyOwner::class)->of($media, $target->class, $target))->toBe(PolicyOwnership::Own)
        ->and(app(PolicyOwner::class)->of($media, '\\'.strtolower((string) $target->class), $target))->toBe(PolicyOwnership::Own);
});

it('says Own for a policy named after the model beside or below it', function (string $model, string $policy, bool $byGuess): void {
    $tree = HostTree::make();
    $model = $tree->model($model);
    $policy = finProtectorOwnerPolicy($tree, $policy);

    // None of these is the target: only the policy's name and place say whose it is.
    expect(app(PolicyTargets::class)->for($model)->class)->not->toBe($policy);

    if ($byGuess) {
        expect(finProtectorOwnerInForce($model))->toBe($policy);
    }

    expect(finProtectorOwnerOf($model, $policy))->toBe('own');

    if (! $byGuess) {
        // Handed in as a host's callback would give it: the owner reads the name and loads no policy.
        expect(class_exists($policy, false))->toBeFalse();
    }
})->with([
    'beside a model under Models, found by the guess' => ['Models\\Blog\\Post', 'Models\\Blog\\Policies\\PostPolicy', true],
    'in Models\\Policies with the model\'s folders, found by the guess' => ['Models\\Blog\\Post', 'Models\\Policies\\Blog\\PostPolicy', true],
    'in Models\\Policies for a model directly in Models, found by the guess' => ['Models\\Post', 'Models\\Policies\\PostPolicy', true],
    'in the model\'s own namespace, as a host\'s callback gives it' => ['Domain\\Billing\\Invoice', 'Domain\\Billing\\InvoicePolicy', false],
    'deeper below the model' => ['Domain\\Billing\\Invoice', 'Domain\\Billing\\Rules\\Policies\\InvoicePolicy', false],
]);

it('does not take a policy for the model\'s own by a name or a place that only comes close', function (string $model, string $policy, string $ownership): void {
    $tree = HostTree::make();
    $model = $tree->model($model);
    $policy = finProtectorOwnerPolicy($tree, $policy);

    expect(finProtectorOwnerOf($model, $policy))->toBe($ownership)
        ->and(class_exists($policy, false))->toBeFalse();
})->with([
    'a namespace that only begins like the model\'s' => ['Models\\Blog\\Post', 'Models\\Blogs\\PostPolicy', 'still-answering'],
    'a folder beside the model\'s' => ['Domain\\Sales\\Invoice', 'Domain\\Shop\\Policies\\InvoicePolicy', 'still-answering'],
    'below the model, under another name' => ['Models\\Blog\\Post', 'Models\\Blog\\Policies\\CommentPolicy', 'unplaced'],
    'below the model, under a name that only ends like the model\'s' => ['Models\\Blog\\Post', 'Models\\Blog\\Policies\\BlogPostPolicy', 'unplaced'],
]);

it('says Namesake for the model in a folder and Own for the flat model, where only the flat policy is on disk', function (): void {
    $tree = HostTree::make();
    $flatModel = $tree->model('Models\\Post');
    $nested = $tree->model('Models\\Blog\\Post');
    $flat = finProtectorOwnerPolicy($tree, 'Policies\\PostPolicy');

    expect(finProtectorOwnerInForce($nested))->toBe($flat)
        ->and(finProtectorOwnerInForce($flatModel))->toBe($flat)
        ->and(finProtectorOwnerOf($nested, finProtectorOwnerInForce($nested)))->toBe('namesake')
        ->and(finProtectorOwnerOf($flatModel, finProtectorOwnerInForce($flatModel)))->toBe('own');
});

it('says StillAnswering where the flat policy answers a model and no model it is named for exists', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');
    $invoice = $tree->model('Domain\\Billing\\Invoice');
    $postPolicy = finProtectorOwnerPolicy($tree, 'Policies\\PostPolicy');
    $invoicePolicy = finProtectorOwnerPolicy($tree, 'Policies\\InvoicePolicy');

    expect(finProtectorOwnerInForce($post))->toBe($postPolicy)
        ->and(finProtectorOwnerOf($post, finProtectorOwnerInForce($post)))->toBe('still-answering')
        // The same for a model outside Models, which the flat policy answers too.
        ->and(finProtectorOwnerInForce($invoice))->toBe($invoicePolicy)
        ->and(finProtectorOwnerOf($invoice, finProtectorOwnerInForce($invoice)))->toBe('still-answering');
});

it('gives a class that fits no rule a case of its own, and not the one for a shared policy', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $rules = finProtectorOwnerPolicy($tree, 'Models\\PostRules');

    // A naming rule of the host's own: Laravel finds the class for this model, and for no other.
    Gate::guessPolicyNamesUsing(static fn (string $class): string => $class.'Rules');

    $target = app(PolicyTargets::class)->for($post);
    $ownership = app(PolicyOwner::class)->of($post, finProtectorOwnerInForce($post), $target);

    expect(finProtectorOwnerInForce($post))->toBe($rules)
        // Registered for nothing, named for no model, and not the target.
        ->and(in_array($rules, Gate::policies(), true))->toBeFalse()
        ->and(app(PolicyOwner::class)->namedFor($rules))->toBeNull()
        ->and($target->class)->not->toBe($rules)
        ->and($ownership)->toBe(PolicyOwnership::Unplaced)
        ->and($ownership)->not->toBe(PolicyOwnership::Shared)
        // Among the models of a run it stays so while Laravel gives the class for this one model alone.
        ->and(finProtectorOwnerValues(app(PolicyOwner::class)->among([$post => $rules], [$post => $target])))->toBe([$post => 'unplaced']);
});

it('says Shared for a class a host\'s callback gives for every model', function (string $name): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $comment = $tree->model('Models\\Blog\\Comment');
    $everything = finProtectorOwnerPolicy($tree, $name);

    Gate::guessPolicyNamesUsing(static fn (string $class): string => $everything);

    [$policies, $targets] = finProtectorOwnerAsked([$post, $comment]);

    expect(finProtectorOwnerInForce($post))->toBe($everything)
        ->and(finProtectorOwnerInForce($comment))->toBe($everything)
        // One model alone cannot show it: no rule places the class for either.
        ->and(finProtectorOwnerOf($post, finProtectorOwnerInForce($post)))->toBe('unplaced')
        ->and(finProtectorOwnerOf($comment, finProtectorOwnerInForce($comment)))->toBe('unplaced')
        // Among the two it is the class Laravel gives for both.
        ->and(finProtectorOwnerValues(app(PolicyOwner::class)->among($policies, $targets)))->toBe([$post => 'shared', $comment => 'shared']);
})->with([
    'a class that is named like no policy' => ['Rules\\Everything'],
    'a class that is named like a policy, for neither model' => ['Rules\\AccessPolicy'],
]);

it('turns a class no rule places into Shared for that model where Laravel gives it for another model too, and leaves the other model\'s answer as it was', function (): void {
    $tree = HostTree::make();
    $rules = $tree->root.'Rules\\TagRules';
    $flat = $tree->root.'Policies\\PostPolicy';

    // The class is the tagged model's own by its attribute, and a rule of the host's own gives it for the comment too.
    $tagged = $tree->model('Models\\Tagged', usePolicy: $rules);
    $comment = $tree->model('Models\\Blog\\Comment');

    // The flat policy still answers for the moved post, and the same rule gives it for the page too.
    $post = $tree->model('Models\\Blog\\Post');
    $page = $tree->model('Models\\Blog\\Page');

    $targets = [];

    foreach ([$tagged, $comment, $post, $page] as $model) {
        $targets[$model] = app(PolicyTargets::class)->for($model);
    }

    // The classes are handed in by hand, as a host's callback would give them.
    expect(finProtectorOwnerOf($tagged, $rules))->toBe('own')
        ->and(finProtectorOwnerOf($comment, $rules))->toBe('unplaced')
        ->and(finProtectorOwnerOf($post, $flat))->toBe('still-answering')
        ->and(finProtectorOwnerOf($page, $flat))->toBe('unplaced')
        // The model the class is placed for keeps its answer, so its policy is edited as before. The other one's sentence is true of two models.
        ->and(finProtectorOwnerValues(app(PolicyOwner::class)->among([$tagged => $rules, $comment => $rules, $post => $flat, $page => $flat], $targets)))->toBe([
            $tagged => 'own',
            $comment => 'shared',
            $post => 'still-answering',
            $page => 'shared',
        ])
        // Whichever of the two comes first.
        ->and(finProtectorOwnerValues(app(PolicyOwner::class)->among([$comment => $rules, $tagged => $rules], $targets)))->toBe([$comment => 'shared', $tagged => 'own']);
});

it('reports a policy that is named for the model at a place none of its own rows names, and does not call it the model\'s own', function (): void {
    $tree = HostTree::make();
    $order = $tree->model('Models\\Shop\\Models\\Order');
    $policy = finProtectorOwnerPolicy($tree, 'Models\\Shop\\Policies\\OrderPolicy');

    // With two Models segments the target is beside the model, and Laravel's guess still reaches this class.
    expect(app(PolicyTargets::class)->for($order)->class)->toBe($tree->root.'Models\\Shop\\Models\\Policies\\OrderPolicy')
        ->and(finProtectorOwnerInForce($order))->toBe($policy)
        ->and(app(PolicyOwner::class)->namedFor($policy))->toBe($order)
        ->and(finProtectorOwnerOf($order, finProtectorOwnerInForce($order)))->toBe('unplaced');
});

it('names the model a policy class is named for, where one exists', function (): void {
    $tree = HostTree::make();
    $owner = app(PolicyOwner::class);

    $post = $tree->model('Models\\Post');
    $nested = $tree->model('Models\\Blog\\Post');
    $invoice = $tree->model('Domain\\Billing\\Invoice');
    $order = $tree->model('Policies\\Shop\\Models\\Order');

    $beside = finProtectorOwnerPolicy($tree, 'Domain\\Billing\\Policies\\InvoicePolicy');

    expect($owner->namedFor($tree->root.'Policies\\PostPolicy'))->toBe($post)
        ->and($owner->namedFor('\\'.$tree->root.'Policies\\PostPolicy'))->toBe($post)
        ->and($owner->namedFor($tree->root.'Policies\\Blog\\PostPolicy'))->toBe($nested)
        // Policies dropped: Laravel's first candidate, and a policy beside its model.
        ->and($owner->namedFor($tree->root.'Models\\Policies\\PostPolicy'))->toBe($post)
        ->and($owner->namedFor($tree->root.'Models\\Policies\\Blog\\PostPolicy'))->toBe($nested)
        ->and($owner->namedFor($beside))->toBe($invoice)
        // No Policies segment at all: the model in the policy's own namespace.
        ->and($owner->namedFor($tree->root.'Domain\\Billing\\InvoicePolicy'))->toBe($invoice)
        // The last Policies segment is the one that is turned.
        ->and($owner->namedFor($tree->root.'Policies\\Shop\\Policies\\OrderPolicy'))->toBe($order)
        ->and($owner->namedFor($tree->root.'Policies\\CommentPolicy'))->toBeNull()
        ->and($owner->namedFor($tree->root.'Policies\\News\\PostPolicy'))->toBeNull()
        ->and($owner->namedFor($tree->root.'Rules\\PostRules'))->toBeNull()
        ->and($owner->namedFor($tree->root.'Models\\Policy'))->toBeNull()
        ->and($owner->namedFor('Policy'))->toBeNull()
        ->and($owner->namedFor(''))->toBeNull()
        // The name is read, the policy is not loaded.
        ->and(class_exists($beside, false))->toBeFalse();
});

it('names the model under Models before the one a dropped segment gives', function (): void {
    $tree = HostTree::make();

    $root = $tree->model('Post');
    $underModels = $tree->model('Models\\Post');

    expect(app(PolicyOwner::class)->namedFor($tree->root.'Policies\\PostPolicy'))->toBe($underModels)
        ->and(app(PolicyOwner::class)->namedFor($tree->root.'PostPolicy'))->toBe($root);
});

it('counts a model whose file fails while it loads as there, and throws nothing', function (): void {
    $tree = HostTree::make();
    $tree->policy('Models\\Broken', "<?php\n\nnamespace ".$tree->root."Models;\n\nclass Broken {\n");
    $nested = $tree->model('Models\\Blog\\Broken');

    // A namesake's policy is never edited for this model, so a model that cannot be read counts as a namesake.
    expect(app(PolicyOwner::class)->namedFor($tree->root.'Policies\\BrokenPolicy'))->toBe($tree->root.'Models\\Broken')
        ->and(finProtectorOwnerOf($nested, $tree->root.'Policies\\BrokenPolicy'))->toBe('namesake');
});

it('finds the policy file a moved model left behind, and does not load it', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');
    $old = finProtectorOwnerPolicy($tree, 'Policies\\News\\PostPolicy');

    // The model moved from Models\News to Models\Blog: Laravel reaches the old policy for nothing.
    expect(finProtectorOwnerInForce($post))->toBeNull();

    $before = $tree->hash();

    expect(app(PolicyOwner::class)->leftBehind($post, app(PolicyTargets::class)->for($post)))->toBe($tree->path('app/Policies/News/PostPolicy.php'))
        ->and(class_exists($old, false))->toBeFalse()
        ->and($tree->hash())->toBe($before);
});

it('finds no file left behind where the old policy\'s class is registered', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');
    $old = finProtectorOwnerPolicy($tree, 'Policies\\News\\PostPolicy');

    Gate::policy($tree->root.'Models\\Archive\\Entry', '\\'.strtolower($old));

    expect(app(PolicyOwner::class)->leftBehind($post, app(PolicyTargets::class)->for($post)))->toBeNull();
});

it('finds no file left behind where the model the old policy is named for exists', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');
    $tree->model('Models\\News\\Post');
    finProtectorOwnerPolicy($tree, 'Policies\\News\\PostPolicy');

    expect(app(PolicyOwner::class)->leftBehind($post, app(PolicyTargets::class)->for($post)))->toBeNull();
});

it('never calls the target\'s own file left behind', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme-like/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $target = app(PolicyTargets::class)->for($media);

    // A package model's policy that an earlier run wrote and nobody registered: the Gate gives nothing, and the file is the target itself.
    $tree->policy((string) $target->class, finProtectorOwnerPolicyCode((string) $target->class));

    expect($target->file)->toBe($tree->path('app/Policies/Vendor/Media/MediaPolicy.php'))
        ->and(is_file((string) $target->file))->toBeTrue()
        ->and(finProtectorOwnerInForce($media))->toBeNull()
        ->and(app(PolicyOwner::class)->leftBehind($media, $target))->toBeNull()
        // It is left out as the target's file and for no other reason: asked with a target that has no file, it is a file like any other.
        ->and(app(PolicyOwner::class)->leftBehind($media, new PolicyTarget(null, null, 'acme-like/media', 'the app\'s root namespace could not be read')))->toBe($target->file);

    // A second file of that name elsewhere is one.
    $tree->policy('Policies\\MediaPolicy', finProtectorOwnerPolicyCode($tree->root.'Policies\\MediaPolicy'));

    expect(app(PolicyOwner::class)->leftBehind($media, $target))->toBe($tree->path('app/Policies/MediaPolicy.php'));
});

it('gives the first file in path order, and passes over a file that does not parse or holds no class', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');
    $target = app(PolicyTargets::class)->for($post);

    $tree->policy('Policies\\Archive\\PostPolicy', "<?php\n\nnamespace ".$tree->root."Policies\\Archive;\n\nclass PostPolicy {\n");
    $tree->policy('Policies\\Drafts\\PostPolicy', "<?php\n\nnamespace ".$tree->root."Policies\\Drafts;\n\ninterface PostPolicy\n{\n}\n");
    $tree->policy('Policies\\Empty\\PostPolicy', '');

    expect(app(PolicyOwner::class)->leftBehind($post, $target))->toBeNull();

    finProtectorOwnerPolicy($tree, 'Policies\\News\\PostPolicy');
    finProtectorOwnerPolicy($tree, 'Policies\\Magazine\\PostPolicy');

    expect(app(PolicyOwner::class)->leftBehind($post, $target))->toBe($tree->path('app/Policies/Magazine/PostPolicy.php'));
});

it('finds a file left behind outside Models, in any Policies folder of the app folder', function (): void {
    $tree = HostTree::make();
    $invoice = $tree->model('Domain\\Sales\\Invoice');
    $old = finProtectorOwnerPolicy($tree, 'Domain\\Shop\\Policies\\InvoicePolicy');

    // Domain\Shop\Invoice moved to Domain\Sales\Invoice.
    expect(finProtectorOwnerInForce($invoice))->toBeNull()
        ->and(app(PolicyOwner::class)->leftBehind($invoice, app(PolicyTargets::class)->for($invoice)))->toBe($tree->path('app/Domain/Shop/Policies/InvoicePolicy.php'))
        ->and(class_exists($old, false))->toBeFalse();
});

it('finds a file left behind in a module\'s Policies folder, outside the app folder', function (): void {
    $tree = HostTree::make();
    $modules = "Modules{$tree->id}\\";

    $tree->source($modules, 'modules');

    $order = $tree->modelAt($modules.'Sales\\Models\\Order', 'modules/Sales/Models/Order.php');
    $old = $tree->file('modules/Shop/Policies/OrderPolicy.php', finProtectorOwnerPolicyCode($modules.'Shop\\Policies\\OrderPolicy'));

    expect(finProtectorOwnerInForce($order))->toBeNull()
        ->and(app(PolicyOwner::class)->leftBehind($order, app(PolicyTargets::class)->for($order)))->toBe($old)
        ->and(class_exists($modules.'Shop\\Policies\\OrderPolicy', false))->toBeFalse();
});

it('never gives a file under a vendor folder, node_modules, a folder that begins with a dot or a link, nor one with no Policies folder above it', function (): void {
    $tree = HostTree::make();
    $invoice = $tree->model('Domain\\Sales\\Invoice');
    $target = app(PolicyTargets::class)->for($invoice);

    // Two source folders under the tree's vendor folder: a package's, and a second folder of the root namespace.
    $tree->packageModel('acme-like/billing', "Acme{$tree->id}\\Billing\\", 'Models\\Thing');
    $tree->source($tree->root, 'vendor/laravel/pint/app', first: true);

    $decoys = [
        'vendor/acme-like/billing/src/Policies/InvoicePolicy.php',
        'vendor/laravel/pint/app/Policies/InvoicePolicy.php',
        'app/Domain/vendor/Policies/InvoicePolicy.php',
        'app/node_modules/billing/Policies/InvoicePolicy.php',
        'app/.cache/Policies/InvoicePolicy.php',
        'outside/Policies/InvoicePolicy.php',
        // No folder named Policies above these, inside the source folder.
        'app/Domain/Shop/InvoicePolicy.php',
        'app/Domain/OldPolicies/InvoicePolicy.php',
        'app/InvoicePolicy.php',
    ];

    foreach ($decoys as $number => $decoy) {
        // Each would be an answer if it were listed: its class is registered nowhere and named for no model.
        $tree->file($decoy, finProtectorOwnerPolicyCode($tree->root."Decoy{$number}\\Policies\\InvoicePolicy"));
    }

    symlink($tree->path('outside'), $tree->path('app/Linked'));

    expect(is_file($tree->path('app/Linked/Policies/InvoicePolicy.php')))->toBeTrue()
        ->and(app(PolicyOwner::class)->leftBehind($invoice, $target))->toBeNull();

    $old = finProtectorOwnerPolicy($tree, 'Domain\\Shop\\Policies\\InvoicePolicy');

    expect(app(PolicyOwner::class)->leftBehind($invoice, $target))->toBe($tree->path('app/Domain/Shop/Policies/InvoicePolicy.php'))
        ->and(class_exists($old, false))->toBeFalse();
});

it('never gives a file of another project whose class loader is registered in the same process', function (): void {
    $other = HostTree::make();
    $other->policy('Policies\\Shop\\InvoicePolicy', finProtectorOwnerPolicyCode($other->root.'Policies\\Shop\\InvoicePolicy'));

    // The second tree takes the layout over: the first one's app folder is outside the project now, and its loader still maps it.
    $tree = HostTree::make();
    $invoice = $tree->model('Domain\\Sales\\Invoice');

    expect(app(PolicyOwner::class)->leftBehind($invoice, app(PolicyTargets::class)->for($invoice)))->toBeNull();
});

it('takes a link to a folder that is named like a policy file for no file, and a link to a policy file for the file', function (): void {
    $tree = HostTree::make();
    $invoice = $tree->model('Domain\\Sales\\Invoice');
    $target = app(PolicyTargets::class)->for($invoice);

    mkdir($tree->path('app/Domain/Shop/Policies'), 0777, true);
    mkdir($tree->path('outside/folder'), 0777, true);
    symlink($tree->path('outside/folder'), $tree->path('app/Domain/Shop/Policies/InvoicePolicy.php'));

    expect(app(PolicyOwner::class)->leftBehind($invoice, $target))->toBeNull();

    unlink($tree->path('app/Domain/Shop/Policies/InvoicePolicy.php'));
    $kept = $tree->file('outside/kept.php', finProtectorOwnerPolicyCode($tree->root.'Domain\\Shop\\Policies\\InvoicePolicy'));
    symlink($kept, $tree->path('app/Domain/Shop/Policies/InvoicePolicy.php'));

    expect(app(PolicyOwner::class)->leftBehind($invoice, $target))->toBe($tree->path('app/Domain/Shop/Policies/InvoicePolicy.php'));
});

it('lists the source folders once for all models: the cost rule of one listing per run, so a file written after the first question is not seen', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Blog\\Post');
    $invoice = $tree->model('Domain\\Sales\\Invoice');
    finProtectorOwnerPolicy($tree, 'Policies\\News\\PostPolicy');

    $owner = app(PolicyOwner::class);

    expect($owner->leftBehind($post, app(PolicyTargets::class)->for($post)))->toBe($tree->path('app/Policies/News/PostPolicy.php'));

    finProtectorOwnerPolicy($tree, 'Domain\\Shop\\Policies\\InvoicePolicy');

    expect($owner->leftBehind($invoice, app(PolicyTargets::class)->for($invoice)))->toBeNull()
        ->and($owner->leftBehind($post, app(PolicyTargets::class)->for($post)))->toBe($tree->path('app/Policies/News/PostPolicy.php'))
        // A new owner, as a new run has one, lists again.
        ->and(app(PolicyOwner::class)->leftBehind($invoice, app(PolicyTargets::class)->for($invoice)))->toBe($tree->path('app/Domain/Shop/Policies/InvoicePolicy.php'));
});

it('finds nothing left behind, and throws nothing, where the app folder is not there', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme-like/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $target = app(PolicyTargets::class)->for($media);

    // The tree puts an empty Providers folder under app: it goes first.
    rmdir($tree->path('app/Providers'));
    rmdir($tree->path('app'));

    expect(app(PolicyOwner::class)->leftBehind($media, $target))->toBeNull();
});

it('turns two models whose still-answering policy is one class into Shared, and leaves one of them alone as it was', function (): void {
    $tree = HostTree::make();
    $blog = $tree->model('Models\\Blog\\Post');
    $news = $tree->model('Models\\News\\Post');
    $flat = finProtectorOwnerPolicy($tree, 'Policies\\PostPolicy');

    [$policies, $targets] = finProtectorOwnerAsked([$blog, $news]);

    expect($policies)->toBe([$blog => $flat, $news => $flat])
        ->and(finProtectorOwnerOf($blog, $flat))->toBe('still-answering')
        ->and(finProtectorOwnerOf($news, $flat))->toBe('still-answering')
        ->and(finProtectorOwnerValues(app(PolicyOwner::class)->among($policies, $targets)))->toBe([$blog => 'shared', $news => 'shared'])
        // That is why the planner hands over every model, also when a name narrows the run.
        ->and(finProtectorOwnerValues(app(PolicyOwner::class)->among([$blog => $flat], [$blog => $targets[$blog]])))->toBe([$blog => 'still-answering']);
});

it('turns two models whose attributes name one class into Shared', function (): void {
    $tree = HostTree::make();
    $rules = $tree->root.'Rules\\TagRules';

    $first = $tree->model('Models\\Tagged', usePolicy: $rules);
    $second = $tree->model('Models\\Labelled', usePolicy: '\\'.strtolower($rules));
    $targets = [$first => app(PolicyTargets::class)->for($first), $second => app(PolicyTargets::class)->for($second)];

    // One class, however it is written: PHP takes the two names for the same class.
    expect(finProtectorOwnerOf($first, $rules))->toBe('own')
        ->and(finProtectorOwnerOf($second, $rules))->toBe('own')
        ->and(finProtectorOwnerValues(app(PolicyOwner::class)->among([$first => $rules, $second => '\\'.strtolower($rules)], $targets)))->toBe([$first => 'shared', $second => 'shared']);
});

it('counts an own and a still-answering model of one class together', function (): void {
    $tree = HostTree::make();
    $flat = $tree->root.'Policies\\PostPolicy';

    $article = $tree->model('Models\\Article', usePolicy: $flat);
    $post = $tree->model('Models\\Blog\\Post');
    $targets = [$article => app(PolicyTargets::class)->for($article), $post => app(PolicyTargets::class)->for($post)];

    expect(finProtectorOwnerOf($article, $flat))->toBe('own')
        ->and(finProtectorOwnerOf($post, $flat))->toBe('still-answering')
        ->and(finProtectorOwnerValues(app(PolicyOwner::class)->among([$article => $flat, $post => $flat], $targets)))->toBe([$article => 'shared', $post => 'shared']);
});

it('leaves an own policy beside a namesake as it is', function (): void {
    $tree = HostTree::make();
    $flatModel = $tree->model('Models\\Post');
    $nested = $tree->model('Models\\Blog\\Post');
    $flat = finProtectorOwnerPolicy($tree, 'Policies\\PostPolicy');

    [$policies, $targets] = finProtectorOwnerAsked([$flatModel, $nested]);

    expect($policies)->toBe([$flatModel => $flat, $nested => $flat])
        ->and(finProtectorOwnerValues(app(PolicyOwner::class)->among($policies, $targets)))->toBe([$flatModel => 'own', $nested => 'namesake']);
});

it('leaves an own policy beside a parent\'s as it is, and keeps every other answer and the order of the models', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $draft = $tree->model('Models\\Special\\Draft', extends: $post);
    $comment = $tree->model('Models\\Comment');
    $page = $tree->model('Models\\Page');
    $note = $tree->model('Models\\Note');
    $rules = finProtectorOwnerPolicy($tree, 'Rules\\PostRules');
    $commentPolicy = finProtectorOwnerPolicy($tree, 'Policies\\CommentPolicy');

    Gate::policy($post, $rules);

    [$policies, $targets] = finProtectorOwnerAsked([$page, $draft, $comment, $post, $note]);

    // Two models with no policy have nothing in common: None is no class.
    expect($policies)->toBe([$page => null, $draft => $rules, $comment => $commentPolicy, $post => $rules, $note => null])
        ->and(finProtectorOwnerValues(app(PolicyOwner::class)->among($policies, $targets)))->toBe([
            $page => 'none',
            $draft => 'parent',
            $comment => 'own',
            $post => 'own',
            $note => 'none',
        ])
        ->and(app(PolicyOwner::class)->among([], []))->toBe([]);
});

it('tells a model whose target is not handed over by its other rows, and throws nothing', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $rules = finProtectorOwnerPolicy($tree, 'Rules\\PostRules');

    Gate::policy($post, $rules);

    expect(finProtectorOwnerValues(app(PolicyOwner::class)->among([$post => $rules], [])))->toBe([$post => 'own']);
});

it('lists a policy of the app that is in force for no model, as a full path', function (): void {
    $tree = HostTree::make();
    finProtectorOwnerPolicy($tree, 'Policies\\OrphanPolicy');

    expect(app(PolicyOwner::class)->unused([]))->toBe([$tree->path('app/Policies/OrphanPolicy.php')]);
});

it('does not list a policy handed over as in force, in whatever case and with or without a leading backslash', function (): void {
    $tree = HostTree::make();
    $policy = finProtectorOwnerPolicy($tree, 'Policies\\OrphanPolicy');

    foreach ([$policy, '\\'.$policy, strtoupper($policy), '\\'.strtolower($policy)] as $inForce) {
        expect(app(PolicyOwner::class)->unused([$inForce]))->toBe([], $inForce);
    }
});

it('does not list a policy registered for a class that exists, a model or an interface, and lists one registered for a class that does not', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $ofModel = finProtectorOwnerPolicy($tree, 'Policies\\ArticlePolicy');
    $ofContract = finProtectorOwnerPolicy($tree, 'Policies\\ContractPolicy');
    $ofNothing = finProtectorOwnerPolicy($tree, 'Policies\\GhostPolicy');

    // Laravel answers with an interface's policy for every model that implements it.
    Gate::policy($post, '\\'.strtoupper($ofModel));
    Gate::policy(Stringable::class, $ofContract);
    Gate::policy($tree->root.'Models\\Gone', $ofNothing);

    expect(app(PolicyOwner::class)->unused([]))->toBe([$tree->path('app/Policies/GhostPolicy.php')]);
});

it('does not list a policy Laravel finds for a model no resource shows, and lists it while another policy is registered for that model', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    finProtectorOwnerPolicy($tree, 'Policies\\PostPolicy');
    $rules = finProtectorOwnerPolicy($tree, 'Rules\\PostRules');

    expect(app(PolicyOwner::class)->unused([]))->toBe([]);

    Gate::policy($post, $rules);

    expect(app(PolicyOwner::class)->unused([]))->toBe([$tree->path('app/Policies/PostPolicy.php')]);
});

it('does not list a file with two classes of which one is in force', function (): void {
    $tree = HostTree::make();
    $tree->policy('Policies\\OrphanPolicy', "<?php\n\nnamespace {$tree->root}Policies;\n\nclass FirstPolicy\n{\n}\n\nclass SecondPolicy\n{\n}\n");

    expect(app(PolicyOwner::class)->unused([$tree->root.'Policies\\SecondPolicy']))->toBe([])
        ->and(app(PolicyOwner::class)->unused([$tree->root.'Policies\\ThirdPolicy']))->toBe([$tree->path('app/Policies/OrphanPolicy.php')]);
});

it('lists the policy of a model whose policy cannot be made, and throws nothing', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode($tree->root.'Policies\\PostPolicy', "    public function __construct()\n    {\n        throw new \\RuntimeException('not today');\n    }\n"));

    expect(fn () => Gate::getPolicyFor($post))->toThrow(RuntimeException::class, 'not today')
        ->and(app(PolicyOwner::class)->unused([]))->toBe([$tree->path('app/Policies/PostPolicy.php')]);
});

it('gives the unused files as full paths, sorted as bytes over the whole list', function (): void {
    $tree = HostTree::make();

    foreach (['Policies\\ZebraPolicy', 'Policies\\Blog\\AlphaPolicy', 'Domain\\Policies\\ZebraPolicy', 'Policies\\AlphaPolicy', 'Policies\\blog\\ZebraPolicy'] as $name) {
        finProtectorOwnerPolicy($tree, $name);
    }

    // By file name first, the two Alphas would stand before the Zebras.
    expect(app(PolicyOwner::class)->unused([]))->toBe(array_map($tree->path(...), [
        'app/Domain/Policies/ZebraPolicy.php',
        'app/Policies/AlphaPolicy.php',
        'app/Policies/Blog/AlphaPolicy.php',
        'app/Policies/ZebraPolicy.php',
        'app/Policies/blog/ZebraPolicy.php',
    ]));
});

it('never lists a file that is no policy of the app\'s own, or of which nothing can be said', function (string $file, string $code): void {
    $tree = HostTree::make();
    finProtectorOwnerPolicy($tree, 'Policies\\OrphanPolicy');
    $tree->source($tree->root.'Billing\\', 'vendor/acme-like/billing/src');
    $tree->file($file, str_replace('{root}', $tree->root, $code));

    // The orphan beside it is listed, so the reading ran.
    expect(app(PolicyOwner::class)->unused([]))->toBe([$tree->path('app/Policies/OrphanPolicy.php')]);
})->with([
    'a file under vendor' => ['vendor/acme-like/billing/src/Policies/InvoicePolicy.php', "<?php\n\nnamespace {root}Billing\\Policies;\n\nclass InvoicePolicy\n{\n}\n"],
    'a file with no Policies folder above it' => ['app/Domain/InvoicePolicy.php', "<?php\n\nnamespace {root}Domain;\n\nclass InvoicePolicy\n{\n}\n"],
    'a file that is not named as a policy' => ['app/Policies/InvoiceRules.php', "<?php\n\nnamespace {root}Policies;\n\nclass InvoiceRules\n{\n}\n"],
    'a file that does not parse' => ['app/Policies/InvoicePolicy.php', "<?php\n\nnamespace {root}Policies;\n\nclass InvoicePolicy {\n"],
    'an interface' => ['app/Policies/InvoicePolicy.php', "<?php\n\nnamespace {root}Policies;\n\ninterface InvoicePolicy\n{\n}\n"],
    'a trait' => ['app/Policies/InvoicePolicy.php', "<?php\n\nnamespace {root}Policies;\n\ntrait InvoicePolicy\n{\n}\n"],
    'an abstract class' => ['app/Policies/InvoicePolicy.php', "<?php\n\nnamespace {root}Policies;\n\nabstract class InvoicePolicy\n{\n}\n"],
]);

it('never lists a policy file that cannot be read', function (): void {
    $tree = HostTree::make();
    finProtectorOwnerPolicy($tree, 'Policies\\OrphanPolicy');

    // A link to a file that is not there: named like a policy, and nothing opens it, whoever runs the test.
    symlink($tree->path('outside/gone.php'), $tree->path('app/Policies/InvoicePolicy.php'));

    expect(app(PolicyOwner::class)->unused([]))->toBe([$tree->path('app/Policies/OrphanPolicy.php')]);
});

it('lists a file that holds an abstract class and one that is not', function (): void {
    $tree = HostTree::make();
    $tree->policy('Policies\\OrphanPolicy', "<?php\n\nnamespace {$tree->root}Policies;\n\nabstract class BasePolicy\n{\n}\n\nfinal class OrphanPolicy extends BasePolicy\n{\n}\n");

    expect(app(PolicyOwner::class)->unused([]))->toBe([$tree->path('app/Policies/OrphanPolicy.php')])
        // The abstract one alone does not settle the file.
        ->and(app(PolicyOwner::class)->unused([$tree->root.'Policies\\BasePolicy']))->toBe([$tree->path('app/Policies/OrphanPolicy.php')]);
});

it('loads no policy class to list a file that is named for no model, and changes no file', function (): void {
    $tree = HostTree::make();
    $policy = finProtectorOwnerPolicy($tree, 'Policies\\OrphanPolicy');
    $before = $tree->hash();

    expect(app(PolicyOwner::class)->unused([]))->toBe([$tree->path('app/Policies/OrphanPolicy.php')])
        ->and(class_exists($policy, false))->toBeFalse()
        ->and($tree->hash())->toBe($before);
});

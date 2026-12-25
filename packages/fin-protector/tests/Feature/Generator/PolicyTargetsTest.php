<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Generator\PolicyTarget;
use FinityLabs\FinProtector\Generator\PolicyTargets;
use FinityLabs\FinProtector\Registry\PackageLocator;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;

/**
 * Where a model's policy goes. Three rows: a namespace with exactly one
 * Models segment has that segment turned into Policies; any other model of
 * the app gets its policy beside it in a Policies folder; a model of a
 * Composer package gets its policy in the app, under Policies\Vendor and the
 * package's short name.
 *
 * Every class name here stands below a host tree's root namespace, so no
 * expectation writes a literal root.
 */

/**
 * A policy class with an empty body, as a file's text.
 */
function finProtectorTargetPolicyCode(string $class): string
{
    $cut = (int) strrpos($class, '\\');

    return "<?php\n\nnamespace ".substr($class, 0, $cut).";\n\nclass ".substr($class, $cut + 1)."\n{\n}\n";
}

it('puts the policy of a model of the app where the model\'s namespace says', function (string $model, string $class, string $file): void {
    $tree = HostTree::make();

    $target = app(PolicyTargets::class)->for($tree->model($model));

    expect($target)->toBeInstanceOf(PolicyTarget::class)
        ->and($target->class)->toBe($tree->root.$class)
        ->and($target->file)->toBe($tree->path($file))
        ->and($target->package)->toBeNull()
        ->and($target->reason)->toBeNull();
})->with([
    'directly in Models' => ['Models\\Post', 'Policies\\PostPolicy', 'app/Policies/PostPolicy.php'],
    'in a folder of Models' => ['Models\\Blog\\Post', 'Policies\\Blog\\PostPolicy', 'app/Policies/Blog/PostPolicy.php'],
    'two folders below Models' => ['Models\\Shop\\Sub\\Item', 'Policies\\Shop\\Sub\\ItemPolicy', 'app/Policies/Shop/Sub/ItemPolicy.php'],
    'Models below another folder' => ['Shop\\Models\\Order', 'Shop\\Policies\\OrderPolicy', 'app/Shop/Policies/OrderPolicy.php'],
    'outside Models: beside the model' => ['Domain\\Billing\\Invoice', 'Domain\\Billing\\Policies\\InvoicePolicy', 'app/Domain/Billing/Policies/InvoicePolicy.php'],
    'two Models segments: beside the model' => ['Models\\Shop\\Models\\Order', 'Models\\Shop\\Models\\Policies\\OrderPolicy', 'app/Models/Shop/Models/Policies/OrderPolicy.php'],
    'a folder whose name only holds the word Models: beside the model' => ['ModelsArchive\\Post', 'ModelsArchive\\Policies\\PostPolicy', 'app/ModelsArchive/Policies/PostPolicy.php'],
    'directly in the root namespace: beside the model' => ['Post', 'Policies\\PostPolicy', 'app/Policies/PostPolicy.php'],
]);

it('puts a module\'s policy into the module\'s own folder, by the same two rows', function (): void {
    $tree = HostTree::make();
    $modules = "Modules{$tree->id}\\";

    $tree->source($modules, 'modules');

    $order = app(PolicyTargets::class)->for($tree->modelAt($modules.'Shop\\Models\\Order', 'modules/Shop/Models/Order.php'));
    $ledger = app(PolicyTargets::class)->for($tree->modelAt($modules.'Billing\\Ledger', 'modules/Billing/Ledger.php'));

    expect($order->class)->toBe($modules.'Shop\\Policies\\OrderPolicy')
        ->and($order->file)->toBe($tree->path('modules/Shop/Policies/OrderPolicy.php'))
        ->and($order->package)->toBeNull()
        ->and($order->reason)->toBeNull()
        ->and($ledger->class)->toBe($modules.'Billing\\Policies\\LedgerPolicy')
        ->and($ledger->file)->toBe($tree->path('modules/Billing/Policies/LedgerPolicy.php'))
        ->and($ledger->package)->toBeNull()
        ->and($ledger->reason)->toBeNull();
});

it('puts the policy of a package\'s model into the app, under Policies\\Vendor and the package\'s short name, and never under a vendor folder', function (): void {
    $tree = HostTree::make();
    $prefix = "SpatieLike{$tree->id}\\Permission\\";

    $role = $tree->packageModel('spatie-like/laravel-permission', $prefix, 'Models\\Role');
    $nested = $tree->packageModel('spatie-like/laravel-permission', $prefix, 'Models\\Access\\Permission');

    $target = app(PolicyTargets::class)->for($role);
    $layout = app(HostLayout::class);

    expect($target->class)->toBe($tree->root.'Policies\\Vendor\\LaravelPermission\\RolePolicy')
        ->and($target->file)->toBe($tree->path('app/Policies/Vendor/LaravelPermission/RolePolicy.php'))
        // The full Composer name: it is what a line of output names.
        ->and($target->package)->toBe('spatie-like/laravel-permission')
        ->and($target->reason)->toBeNull()
        ->and($layout->inVendor($target->file))->toBeFalse()
        ->and($layout->inProject($target->file))->toBeTrue()
        ->and($layout->inVendor((string) (new ReflectionClass($role))->getFileName()))->toBeTrue();

    // The package's own folders below its source folder are not carried over.
    expect(app(PolicyTargets::class)->for($nested)->class)->toBe($tree->root.'Policies\\Vendor\\LaravelPermission\\PermissionPolicy')
        ->and(app(PolicyTargets::class)->for($nested)->file)->toBe($tree->path('app/Policies/Vendor/LaravelPermission/PermissionPolicy.php'));
});

it('names the folder under Policies\\Vendor by the package\'s name after the slash, in studly case', function (string $package, string $folder): void {
    $tree = HostTree::make();

    $target = app(PolicyTargets::class)->for($tree->packageModel($package, "Acme{$tree->id}\\Pkg\\", 'Models\\Media'));

    expect($target->class)->toBe($tree->root.'Policies\\Vendor\\'.$folder.'\\MediaPolicy')
        ->and($target->file)->toBe($tree->path('app/Policies/Vendor/'.$folder.'/MediaPolicy.php'))
        ->and($target->package)->toBe($package)
        ->and($target->reason)->toBeNull();
})->with([
    'one word' => ['acme-like/media', 'Media'],
    'a dash' => ['acme-like/laravel-permission', 'LaravelPermission'],
    'an underscore' => ['acme-like/activity_log', 'ActivityLog'],
    'a digit inside' => ['acme-like/php8-helpers', 'Php8Helpers'],
    'the vendor part plays no part' => ['laravel-permission/media', 'Media'],
]);

it('gives a reason and no path where the package\'s name cannot be part of a class name', function (string $package): void {
    $tree = HostTree::make();

    $target = app(PolicyTargets::class)->for($tree->packageModel($package, "Acme{$tree->id}\\Pkg\\", 'Models\\Media'));

    expect($target->class)->toBeNull()
        ->and($target->file)->toBeNull()
        ->and($target->package)->toBe($package)
        ->and($target->reason)->toBe('the package\'s name cannot be part of a class name');
})->with([
    'a dot' => ['acme-like/jquery.ui'],
    'a digit first' => ['acme-like/2fa'],
]);

it('gives two packages whose names end alike one target file, and tells them apart by their full names alone', function (): void {
    $tree = HostTree::make();

    $first = app(PolicyTargets::class)->for($tree->packageModel('acme-like/media', "Acme{$tree->id}\\Media\\", 'Models\\Media'));
    $second = app(PolicyTargets::class)->for($tree->packageModel('other-like/media', "Other{$tree->id}\\Media\\", 'Models\\Media'));

    // The planner's refusal of "two models, one file" stands on this: nothing here tells the two apart.
    expect($first->file)->toBe($tree->path('app/Policies/Vendor/Media/MediaPolicy.php'))
        ->and($second->file)->toBe($first->file)
        ->and($second->class)->toBe($first->class)
        ->and($first->package)->toBe('acme-like/media')
        ->and($second->package)->toBe('other-like/media');
});

it('takes the path from the model\'s own file where Composer asks another folder of the root namespace first', function (): void {
    $tree = HostTree::make();

    // As in an app whose root namespace a package maps a second time: the folder under vendor stands first in the map.
    $tree->source($tree->root, 'vendor/laravel/pint/app', first: true);

    $target = app(PolicyTargets::class)->for($tree->model('Models\\Blog\\Post'));

    expect($target->class)->toBe($tree->root.'Policies\\Blog\\PostPolicy')
        ->and($target->file)->toBe($tree->path('app/Policies/Blog/PostPolicy.php'))
        ->and($target->package)->toBeNull()
        ->and($target->reason)->toBeNull()
        ->and(app(HostLayout::class)->inVendor((string) $target->file))->toBeFalse();
});

it('puts the policy into the source folder the model is in, where the root namespace has a second one', function (): void {
    $tree = HostTree::make();

    $tree->source($tree->root, 'src');

    $item = app(PolicyTargets::class)->for($tree->modelAt($tree->root.'Models\\Stock\\Item', 'src/Models/Stock/Item.php'));
    $ledger = app(PolicyTargets::class)->for($tree->modelAt($tree->root.'Domain\\Billing\\Ledger', 'src/Domain/Billing/Ledger.php'));

    expect($item->class)->toBe($tree->root.'Policies\\Stock\\ItemPolicy')
        ->and($item->file)->toBe($tree->path('src/Policies/Stock/ItemPolicy.php'))
        ->and($item->reason)->toBeNull()
        ->and($ledger->class)->toBe($tree->root.'Domain\\Billing\\Policies\\LedgerPolicy')
        ->and($ledger->file)->toBe($tree->path('src/Domain/Billing/Policies/LedgerPolicy.php'))
        ->and($ledger->reason)->toBeNull();
});

it('gives a reason and no path for a model whose file does not follow its namespace, and throws nothing', function (string $class, string $file): void {
    $tree = HostTree::make();
    $class = $tree->root.$class;

    $tree->modelAt($class, $file);
    $tree->classMap($class, $file);

    $before = $tree->hash();
    $target = app(PolicyTargets::class)->for($class);

    expect(class_exists($class, false))->toBeTrue()
        ->and($target->class)->toBeNull()
        ->and($target->file)->toBeNull()
        ->and($target->package)->toBeNull()
        ->and($target->reason)->toBe('the model\'s file does not follow its namespace')
        ->and($tree->hash())->toBe($before);
})->with([
    'under Models, in a folder that is not its namespace' => ['Models\\Legacy\\Report', 'app/old/Report.php'],
    'under Models, the folder above the file fits and the next one does not' => ['Models\\Legacy\\Report', 'app/old/Legacy/Report.php'],
    'under Models, a file with another name' => ['Models\\Report', 'app/Models/reports.php'],
    'under Models, with fewer folders above the file than the namespace has' => ['Models\\A\\B\\C\\D\\E\\F\\G\\Report', 'Report.php'],
    'outside Models, a file with another name' => ['Domain\\Billing\\Statement', 'app/Domain/Billing/statements.php'],
]);

it('gives the same reason, and throws nothing, for a class that does not exist, for one that has no file and for one whose file fails while it loads', function (): void {
    $tree = HostTree::make();
    $tree->policy('Models\\Broken', "<?php\n\nnamespace ".$tree->root."Models;\n\nclass Broken {\n");
    $before = $tree->hash();

    foreach ([$tree->root.'Models\\Missing', $tree->root.'Domain\\Missing', stdClass::class, ArrayObject::class, $tree->root.'Models\\Broken'] as $class) {
        $target = app(PolicyTargets::class)->for($class);

        expect($target->class)->toBeNull()
            ->and($target->file)->toBeNull()
            ->and($target->package)->toBeNull()
            ->and($target->reason)->toBe('the model\'s file does not follow its namespace');
    }

    expect($tree->hash())->toBe($before);
});

it('gives a package\'s model a reason where the app\'s root namespace could not be read, and an app model still its target', function (): void {
    $tree = HostTree::make();

    $media = $tree->packageModel('acme-like/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $post = $tree->model('Models\\Blog\\Post');

    $targets = new PolicyTargets(
        new HostLayout($tree->path(), $tree->path('app'), null, [$tree->path('vendor')]),
        app(PackageLocator::class),
    );

    expect($targets->for($media)->class)->toBeNull()
        ->and($targets->for($media)->file)->toBeNull()
        ->and($targets->for($media)->package)->toBe('acme-like/media')
        ->and($targets->for($media)->reason)->toBe('the app\'s root namespace could not be read')
        ->and($targets->for($post)->class)->toBe($tree->root.'Policies\\Blog\\PostPolicy')
        ->and($targets->for($post)->file)->toBe($tree->path('app/Policies/Blog/PostPolicy.php'))
        ->and($targets->for($post)->reason)->toBeNull();
});

it('builds a package model\'s target from the layout\'s app folder and root namespace, whatever they are', function (): void {
    $tree = HostTree::make();

    $media = $tree->packageModel('acme-like/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $targets = new PolicyTargets(
        new HostLayout($tree->path(), $tree->path('source/main'), 'Acme\\Host\\', [$tree->path('vendor')]),
        app(PackageLocator::class),
    );

    expect($targets->for($media)->class)->toBe('Acme\\Host\\Policies\\Vendor\\Media\\MediaPolicy')
        ->and($targets->for($media)->file)->toBe($tree->path('source/main/Policies/Vendor/Media/MediaPolicy.php'))
        ->and($targets->for($media)->package)->toBe('acme-like/media');
});

it('takes a model\'s name with a leading backslash as the same class', function (): void {
    $tree = HostTree::make();

    $post = $tree->model('Models\\Blog\\Post');
    $media = $tree->packageModel('acme-like/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    expect(app(PolicyTargets::class)->for('\\'.$post))->toEqual(app(PolicyTargets::class)->for($post))
        ->and(app(PolicyTargets::class)->for('\\'.$post)->file)->toBe($tree->path('app/Policies/Blog/PostPolicy.php'))
        ->and(app(PolicyTargets::class)->for('\\'.$media))->toEqual(app(PolicyTargets::class)->for($media))
        ->and(app(PolicyTargets::class)->for('\\'.$media)->package)->toBe('acme-like/media');
});

it('loads no policy class and writes nothing while it works a target out', function (): void {
    $tree = HostTree::make();

    $post = $tree->model('Models\\Blog\\Post');
    $media = $tree->packageModel('acme-like/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $policies = [
        $tree->root.'Policies\\Blog\\PostPolicy',
        $tree->root.'Models\\Blog\\Policies\\PostPolicy',
        $tree->root.'Policies\\PostPolicy',
        $tree->root.'Policies\\Vendor\\Media\\MediaPolicy',
    ];

    foreach ($policies as $policy) {
        $tree->policy($policy, finProtectorTargetPolicyCode($policy));
    }

    $before = $tree->hash();

    expect(app(PolicyTargets::class)->for($post)->class)->toBe($policies[0])
        ->and(app(PolicyTargets::class)->for($media)->class)->toBe($policies[3])
        ->and($tree->hash())->toBe($before)
        // The model of the app is read through reflection, so it is loaded. A package's model need not be.
        ->and(class_exists($post, false))->toBeTrue();

    foreach ($policies as $policy) {
        expect(class_exists($policy, false))->toBeFalse();
    }
});

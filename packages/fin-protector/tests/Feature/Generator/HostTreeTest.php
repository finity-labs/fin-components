<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Files\FileWriter;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Registry\PackageLocator;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as BaseUser;

/**
 * The harness of the generator's tests, held by itself: the two panels that
 * carry nothing of the package's fixtures, and the host tree every later
 * test of this folder builds its models, resources and policies in.
 *
 * None of these tests waits for the generator: the harness is test code and
 * is there before the first class it serves.
 */

/**
 * The Composer loaders registered for autoloading that map the tree's root
 * namespace.
 *
 * @return list<ClassLoader>
 */
function finProtectorHostLoaders(HostTree $tree): array
{
    $loaders = [];

    foreach (spl_autoload_functions() as $function) {
        if (is_array($function) && $function[0] instanceof ClassLoader && isset($function[0]->getPrefixesPsr4()[$tree->root])) {
            $loaders[] = $function[0];
        }
    }

    return $loaders;
}

/**
 * What one test hands to the test after it.
 *
 * @return ArrayObject<string, string>
 */
function finProtectorHostLeft(): ArrayObject
{
    static $left;

    return $left ??= new ArrayObject;
}

/**
 * Every file and folder under a folder, by path.
 *
 * @return list<string>
 */
function finProtectorHostListing(string $folder): array
{
    $paths = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $item) {
        $paths[] = $item->getPathname();
    }

    sort($paths);

    return $paths;
}

it('runs on two panels that carry no resource, no page and no plugin, on two guards', function (): void {
    expect(array_keys(Filament::getPanels()))->toBe(['desk', 'counter'])
        ->and(Filament::getDefaultPanel()->getId())->toBe('desk')
        ->and(Filament::getPanel('desk')->getResources())->toBe([])
        ->and(Filament::getPanel('counter')->getResources())->toBe([])
        ->and(Filament::getPanel('desk')->getPages())->toBe([])
        ->and(Filament::getPanel('counter')->getPages())->toBe([])
        ->and(Filament::getPanel('desk')->getPlugins())->toBe([])
        ->and(Filament::getPanel('counter')->getPlugins())->toBe([])
        ->and(Filament::getPanel('desk')->getAuthGuard())->toBe('web')
        ->and(Filament::getPanel('counter')->getAuthGuard())->toBe('counter')
        ->and(config('auth.guards.counter'))->toBe(['driver' => 'session', 'provider' => 'counter-users'])
        ->and(config('auth.providers.counter-users'))->toBe(['driver' => 'eloquent', 'model' => User::class])
        ->and(app(PermissionRegistry::class)->entities())->toBe([]);
});

it('cannot write into the test application\'s own folders where a test forgot its tree', function (): void {
    $layout = app(HostLayout::class);
    $target = app_path('Policies/PostPolicy.php');

    expect($layout->basePath)->toBe(base_path())
        ->and($layout->inVendor($target))->toBeTrue()
        ->and(app(FileWriter::class)->write($target, "<?php\n\nclass PostPolicy {}\n"))->toBe('the target is under a vendor folder')
        ->and(file_exists(app_path('Policies')))->toBeFalse();
});

it('makes a folder of its own in the temporary folder and binds the host layout to it', function (): void {
    $tree = HostTree::make();

    expect($tree->id)->toMatch('/^[0-9a-f]{12}$/')
        ->and($tree->path())->toBe(sys_get_temp_dir().'/fin-protector-host-'.$tree->id)
        ->and($tree->root)->toBe('Host'.$tree->id.'\\')
        ->and($tree->path('app/Models'))->toBe($tree->path().'/app/Models')
        ->and(is_dir($tree->path('app')))->toBeTrue()
        ->and(is_dir($tree->path('vendor')))->toBeTrue();

    $layout = app(HostLayout::class);

    expect($layout->basePath)->toBe($tree->path())
        ->and($layout->appPath)->toBe($tree->path('app'))
        ->and($layout->appNamespace)->toBe($tree->root)
        ->and($layout->vendorPaths)->toBe([$tree->path('vendor')])
        ->and($layout->inProject($tree->path('app/Policies/PostPolicy.php')))->toBeTrue()
        ->and($layout->inVendor($tree->path('app/Policies/PostPolicy.php')))->toBeFalse()
        ->and($layout->inVendor($tree->path('vendor/acme/media/src/Policies/MediaPolicy.php')))->toBeTrue();
});

it('gives each tree a folder and a root namespace no other tree has', function (): void {
    $first = HostTree::make();
    $second = HostTree::make();

    expect($second->id)->not->toBe($first->id)
        ->and($second->root)->not->toBe($first->root)
        ->and($second->path())->not->toBe($first->path())
        ->and(app(HostLayout::class)->basePath)->toBe($second->path());
});

it('writes a model of the app that loads, and that the package locator calls the app\'s own', function (): void {
    $tree = HostTree::make();

    $model = $tree->model('Models\\Blog\\Post');

    expect($model)->toBe($tree->root.'Models\\Blog\\Post')
        ->and(class_exists($model))->toBeTrue()
        ->and(is_subclass_of($model, Model::class))->toBeTrue()
        ->and((new ReflectionClass($model))->getFileName())->toBe($tree->path('app/Models/Blog/Post.php'))
        ->and(app(PackageLocator::class)->packageOf($model))->toBeNull()
        ->and(app(PackageLocator::class)->locate($model))->toBe(['package' => null, 'root' => $tree->root]);
});

it('writes a model of a package under the vendor folder, and the package locator names the package', function (): void {
    $tree = HostTree::make();
    $prefix = "Acme{$tree->id}\\Media\\";

    $model = $tree->packageModel('acme/media', $prefix, 'Models\\Media');

    expect($model)->toBe($prefix.'Models\\Media')
        ->and(class_exists($model))->toBeTrue()
        ->and(is_subclass_of($model, Model::class))->toBeTrue()
        ->and((new ReflectionClass($model))->getFileName())->toBe($tree->path('vendor/acme/media/src/Models/Media.php'))
        ->and(app(PackageLocator::class)->packageOf($model))->toBe('media')
        ->and(app(PackageLocator::class)->locate($model))->toBe(['package' => 'acme/media', 'root' => $prefix])
        ->and(app(HostLayout::class)->inVendor($tree->path('vendor/acme/media/src/Models/Media.php')))->toBeTrue();
});

it('refuses to write a class that another tree\'s file was loaded for', function (): void {
    $first = HostTree::make();
    $prefix = "Acme{$first->id}\\Media\\";

    expect(class_exists($first->packageModel('acme/media', $prefix, 'Models\\Media')))->toBeTrue();

    $second = HostTree::make();

    expect(fn () => $second->packageModel('acme/media', $prefix, 'Models\\Media'))->toThrow(LogicException::class, 'is loaded already')
        ->and(file_exists($second->path('vendor/acme/media/src/Models/Media.php')))->toBeFalse();
});

it('writes a user class that extends Laravel\'s base user class, and one that does not', function (): void {
    $tree = HostTree::make();

    $member = $tree->userModel('Models\\Member');
    $clerk = $tree->userModel('Models\\Clerk', extendsBase: false);

    expect($member)->toBe($tree->root.'Models\\Member')
        ->and(is_subclass_of($member, BaseUser::class))->toBeTrue()
        ->and(is_subclass_of($clerk, BaseUser::class))->toBeFalse()
        ->and(is_subclass_of($clerk, Model::class))->toBeTrue()
        ->and(is_subclass_of($clerk, AuthenticatableContract::class))->toBeTrue()
        ->and(is_subclass_of($clerk, AuthorizableContract::class))->toBeTrue()
        ->and((new $member)->getTable())->toBe('users')
        ->and((new $clerk)->getTable())->toBe('users')
        ->and((new $clerk(['id' => 7]))->getAuthIdentifier())->toBe(7);
});

it('puts a resource for a model on the desk panel, and the registry lists it with the config\'s six abilities', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');

    // Read once before, so the test shows that the registry was told to read again.
    expect(app(PermissionRegistry::class)->entities())->toBe([]);

    $resource = $tree->resource($model);

    expect($resource)->toBe($tree->root.'Filament\\Resources\\Blog\\PostResource')
        ->and(is_file($tree->path('app/Filament/Resources/Blog/PostResource.php')))->toBeTrue()
        ->and(Filament::getPanel('desk')->getResources())->toBe([$resource])
        ->and(Filament::getPanel('counter')->getResources())->toBe([])
        ->and($resource::getModel())->toBe($model)
        ->and(app(PackageLocator::class)->packageOf($resource))->toBeNull()
        ->and(config('fin-protector.overrides'))->toBe([]);

    $entries = app(PermissionRegistry::class)->entities();

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->entity->type)->toBe(EntityType::Resource)
        ->and($entries[0]->entity->class)->toBe($resource)
        ->and($entries[0]->entity->panel)->toBe('desk')
        ->and($entries[0]->entity->model)->toBe($model)
        ->and($entries[0]->keys)->toBe([
            'viewAny' => 'blog.post.viewAny',
            'view' => 'blog.post.view',
            'create' => 'blog.post.create',
            'update' => 'blog.post.update',
            'delete' => 'blog.post.delete',
            'deleteAny' => 'blog.post.deleteAny',
        ]);
});

it('narrows a resource\'s abilities with only and widens them with add, through the config\'s overrides', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');

    $resource = $tree->resource($model, only: ['viewAny', 'update'], add: ['publish', 'mark-paid']);

    expect(config('fin-protector.overrides'))->toBe([$resource => ['only' => ['viewAny', 'update'], 'add' => ['publish', 'mark-paid']]])
        ->and(finProtectorEntry($resource, 'desk')->keys)->toBe([
            'viewAny' => 'blog.post.viewAny',
            'update' => 'blog.post.update',
            'publish' => 'blog.post.publish',
            'mark-paid' => 'blog.post.mark-paid',
        ]);

    // A second resource keeps the first one's entry.
    $other = $tree->resource($tree->model('Models\\Comment'), add: ['approve']);

    expect(array_keys(config('fin-protector.overrides')))->toBe([$resource, $other])
        ->and(array_keys(finProtectorEntry($other, 'desk')->keys))->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny', 'approve'])
        ->and(array_keys(finProtectorEntry($resource, 'desk')->keys))->toBe(['viewAny', 'update', 'publish', 'mark-paid']);
});

it('puts the same resource on the other panel when it is asked for one model twice', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');

    $onDesk = $tree->resource($model, add: ['publish']);
    $onCounter = $tree->resource($model, panel: 'counter');

    expect($onCounter)->toBe($onDesk)
        ->and(Filament::getPanel('desk')->getResources())->toBe([$onDesk])
        ->and(Filament::getPanel('counter')->getResources())->toBe([$onDesk])
        ->and(app(PermissionRegistry::class)->entities())->toHaveCount(2)
        ->and(finProtectorEntry($onDesk, 'counter')->entity->model)->toBe($model)
        ->and(finProtectorEntry($onDesk, 'counter')->keys)->toBe(finProtectorEntry($onDesk, 'desk')->keys)
        ->and(finProtectorEntry($onDesk, 'counter')->keys)->toHaveKey('publish');
});

it('gives the models of two packages that share a short name a resource each', function (): void {
    $tree = HostTree::make();

    $first = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $second = $tree->packageModel('other/media', "Other{$tree->id}\\Media\\", 'Models\\Media');

    $resources = [$tree->resource($first), $tree->resource($second)];

    expect($resources[0])->toBe($tree->root.'Filament\\Resources\\'.$first.'Resource')
        ->and($resources[1])->toBe($tree->root.'Filament\\Resources\\'.$second.'Resource')
        ->and(Filament::getPanel('desk')->getResources())->toBe($resources)
        ->and(finProtectorEntry($resources[0], 'desk')->entity->model)->toBe($first)
        ->and(finProtectorEntry($resources[1], 'desk')->entity->model)->toBe($second);
});

it('writes a policy file as it is given, under the class\'s name below the root namespace or its whole name', function (): void {
    $tree = HostTree::make();
    $code = "<?php\r\n\r\nnamespace ".$tree->root."Policies\\Blog;\r\n\r\nclass PostPolicy\r\n{\r\n\tpublic function before(): ?bool\r\n\t{\r\n\t\treturn null;\r\n\t}\r\n}";

    $file = $tree->policy('Policies\\Blog\\PostPolicy', $code);

    expect($file)->toBe($tree->path('app/Policies/Blog/PostPolicy.php'))
        ->and(file_get_contents($file))->toBe($code)
        ->and($tree->policy($tree->root.'Policies\\Blog\\PostPolicy', '<?php // rewritten'))->toBe($file)
        ->and(file_get_contents($file))->toBe('<?php // rewritten');
});

it('takes one checksum over the tree that moves with a file, a folder, a link and a file\'s content', function (): void {
    $tree = HostTree::make();
    $tree->model('Models\\Post');

    $start = $tree->hash();

    expect($start)->toMatch('/^[0-9a-f]{64}$/')
        ->and($tree->hash())->toBe($start);

    $file = $tree->policy('Policies\\PostPolicy', '<?php // one');
    $withFile = $tree->hash();

    expect($withFile)->not->toBe($start);

    file_put_contents($file, '<?php // two');

    expect($tree->hash())->not->toBe($withFile)->not->toBe($start);

    rename($file, $tree->path('app/Policies/OtherPolicy.php'));
    file_put_contents($tree->path('app/Policies/OtherPolicy.php'), '<?php // one');

    expect($tree->hash())->not->toBe($withFile);

    unlink($tree->path('app/Policies/OtherPolicy.php'));

    // The file is gone and its folder stayed: that is a change too.
    expect($tree->hash())->not->toBe($start);

    rmdir($tree->path('app/Policies'));

    expect($tree->hash())->toBe($start);

    mkdir($tree->path('app/Policies'));
    $withFolder = $tree->hash();
    rename($tree->path('app/Policies'), $tree->path('app/Rules'));

    // An empty folder counts by its path, and not only by being there.
    expect($withFolder)->not->toBe($start)
        ->and($tree->hash())->not->toBe($withFolder)->not->toBe($start);

    rmdir($tree->path('app/Rules'));

    expect($tree->hash())->toBe($start);

    symlink($tree->path('app/Models/Post.php'), $tree->path('app/Models/Link.php'));

    expect($tree->hash())->not->toBe($start);

    unlink($tree->path('app/Models/Link.php'));

    expect($tree->hash())->toBe($start);
});

it('still does not find a class that was asked for before its file was written, until the loader is renewed', function (): void {
    $tree = HostTree::make();
    $class = $tree->root.'Policies\\PostPolicy';

    expect(class_exists($class))->toBeFalse();

    $tree->policy('Policies\\PostPolicy', "<?php\n\nnamespace ".$tree->root."Policies;\n\nclass PostPolicy\n{\n}\n");

    // Composer's loader remembers that it did not find the class.
    expect(class_exists($class))->toBeFalse()
        ->and(finProtectorHostLoaders($tree))->toHaveCount(1);

    $before = finProtectorHostLoaders($tree)[0];

    $tree->renewLoader();

    expect(finProtectorHostLoaders($tree))->toHaveCount(1)
        ->and(finProtectorHostLoaders($tree)[0])->not->toBe($before)
        ->and(ClassLoader::getRegisteredLoaders()[$tree->path('vendor')])->toBe(finProtectorHostLoaders($tree)[0])
        ->and(class_exists($class))->toBeTrue()
        ->and((new ReflectionClass($class))->getFileName())->toBe($tree->path('app/Policies/PostPolicy.php'));
});

it('keeps a package\'s prefix when the loader is renewed', function (): void {
    $tree = HostTree::make();
    $prefix = "Acme{$tree->id}\\Media\\";

    $model = $tree->packageModel('acme/media', $prefix, 'Models\\Media');

    $tree->renewLoader();

    expect(finProtectorHostLoaders($tree)[0]->getPrefixesPsr4())->toBe([
        $tree->root => [$tree->path('app')],
        $prefix => [$tree->path('vendor/acme/media/src')],
    ])
        ->and(class_exists($model))->toBeTrue()
        ->and(app(PackageLocator::class)->locate($model)['package'])->toBe('acme/media');
});

it('writes a model that extends another model of the tree, and one that carries the attribute naming its policy', function (): void {
    $tree = HostTree::make();

    $post = $tree->model('Models\\Post');
    $draft = $tree->model('Models\\Special\\Draft', extends: $post);
    $tagged = $tree->model('Models\\Tagged', usePolicy: $tree->root.'Rules\\TagRules');

    $attributes = (new ReflectionClass($tagged))->getAttributes();

    expect(get_parent_class($draft))->toBe($post)
        ->and(is_subclass_of($draft, Model::class))->toBeTrue()
        ->and((new ReflectionClass($draft))->getFileName())->toBe($tree->path('app/Models/Special/Draft.php'))
        ->and((new ReflectionClass($draft))->getAttributes())->toBe([])
        ->and(get_parent_class($tagged))->toBe(Model::class)
        ->and($attributes)->toHaveCount(1)
        ->and($attributes[0]->getName())->toBe('Illuminate\\Database\\Eloquent\\Attributes\\UsePolicy')
        ->and($attributes[0]->getArguments())->toBe([$tree->root.'Rules\\TagRules'])
        // Reading the attribute's argument asks for no class: the policy it names has no file here.
        ->and(class_exists($tree->root.'Rules\\TagRules', false))->toBeFalse();
});

it('maps a namespace to one more source folder, behind the folders it has or ahead of them', function (): void {
    $tree = HostTree::make();
    $modules = "Modules{$tree->id}\\";

    expect($tree->source($modules, 'modules'))->toBe($tree->path('modules'))
        ->and($tree->source($tree->root, 'src'))->toBe($tree->path('src'))
        ->and($tree->source($tree->root, 'vendor/laravel/pint/app', first: true))->toBe($tree->path('vendor/laravel/pint/app'))
        ->and(is_dir($tree->path('modules')))->toBeTrue()
        ->and(is_dir($tree->path('vendor/laravel/pint/app')))->toBeTrue()
        ->and(finProtectorHostLoaders($tree)[0]->getPrefixesPsr4())->toBe([
            $tree->root => [$tree->path('vendor/laravel/pint/app'), $tree->path('app'), $tree->path('src')],
            $modules => [$tree->path('modules')],
        ]);

    $order = $tree->modelAt($modules.'Shop\\Models\\Order', 'modules/Shop/Models/Order.php');
    $item = $tree->modelAt($tree->root.'Models\\Stock\\Item', 'src/Models/Stock/Item.php');

    expect($order)->toBe($modules.'Shop\\Models\\Order')
        ->and(is_subclass_of($order, Model::class))->toBeTrue()
        ->and((new ReflectionClass($order))->getFileName())->toBe($tree->path('modules/Shop/Models/Order.php'))
        ->and(app(PackageLocator::class)->locate($order))->toBe(['package' => null, 'root' => $modules])
        ->and((new ReflectionClass($item))->getFileName())->toBe($tree->path('src/Models/Stock/Item.php'))
        ->and(app(PackageLocator::class)->locate($item))->toBe(['package' => null, 'root' => $tree->root]);
});

it('finds a class through the class map alone, in a file that does not follow its namespace', function (): void {
    $tree = HostTree::make();
    $class = $tree->root.'Models\\Legacy\\Report';

    $tree->modelAt($class, 'app/old/reports.php');

    expect(class_exists($class))->toBeFalse();

    $tree->renewLoader();
    $tree->classMap($class, 'app/old/reports.php');

    expect(class_exists($class))->toBeTrue()
        ->and((new ReflectionClass($class))->getFileName())->toBe($tree->path('app/old/reports.php'))
        ->and(app(PackageLocator::class)->locate($class))->toBe(['package' => null, 'root' => null]);
});

it('keeps a second source folder and a class map entry when the loader is renewed', function (): void {
    $tree = HostTree::make();
    $modules = "Modules{$tree->id}\\";

    $tree->source($modules, 'modules');
    $tree->classMap($tree->root.'Models\\Legacy\\Report', 'app/old/reports.php');

    $tree->renewLoader();

    expect(finProtectorHostLoaders($tree)[0]->getPrefixesPsr4())->toBe([
        $tree->root => [$tree->path('app')],
        $modules => [$tree->path('modules')],
    ])
        ->and(finProtectorHostLoaders($tree)[0]->getClassMap())->toBe([$tree->root.'Models\\Legacy\\Report' => $tree->path('app/old/reports.php')]);
});

it('writes any file of the tree as it is given, also outside the app folder', function (): void {
    $tree = HostTree::make();

    $file = $tree->file('modules/Shop/Policies/OrderPolicy.php', "<?php\r\n// by hand");

    expect($file)->toBe($tree->path('modules/Shop/Policies/OrderPolicy.php'))
        ->and(file_get_contents($file))->toBe("<?php\r\n// by hand")
        ->and($tree->file('app/.cache/note.txt', 'kept'))->toBe($tree->path('app/.cache/note.txt'));
});

it('is gone after remove(): the folder, the loader, and the layout it bound', function (): void {
    $tree = HostTree::make();
    $tree->model('Models\\Post');
    $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    expect(ClassLoader::getRegisteredLoaders())->toHaveKey($tree->path('vendor'));

    $tree->remove();

    expect(file_exists($tree->path()))->toBeFalse()
        ->and(ClassLoader::getRegisteredLoaders())->not->toHaveKey($tree->path('vendor'))
        ->and(finProtectorHostLoaders($tree))->toBe([])
        ->and(app(HostLayout::class)->basePath)->toBe(base_path());
});

it('removes a folder a test made read-only, and a link without what it leads to', function (): void {
    $tree = HostTree::make();
    $kept = HostTree::make();

    $outside = $kept->policy('Policies\\KeptPolicy', '<?php // kept');

    $tree->policy('Policies\\PostPolicy', '<?php // closed');
    chmod($tree->path('app/Policies'), 0500);
    symlink($outside, $tree->path('app/Linked.php'));
    symlink($kept->path('app'), $tree->path('linked-folder'));

    $tree->remove();

    expect(file_exists($tree->path()))->toBeFalse()
        ->and(file_get_contents($outside))->toBe('<?php // kept')
        ->and(app(HostLayout::class)->basePath)->toBe($kept->path());
});

it('removes every tree that is still there with removeAll()', function (): void {
    $first = HostTree::make();
    $second = HostTree::make();
    $second->remove();
    $third = HostTree::make();

    HostTree::removeAll();

    expect(file_exists($first->path()))->toBeFalse()
        ->and(file_exists($second->path()))->toBeFalse()
        ->and(file_exists($third->path()))->toBeFalse()
        ->and(finProtectorHostLoaders($first))->toBe([])
        ->and(finProtectorHostLoaders($third))->toBe([]);
});

it('leaves a tree to the harness when a test does not remove it', function (): void {
    $tree = HostTree::make();
    $tree->model('Models\\Post');

    finProtectorHostLeft()->exchangeArray(['folder' => $tree->path(), 'vendor' => $tree->path('vendor')]);

    expect(is_dir($tree->path()))->toBeTrue();
});

it('finds the tree of the test before it removed by the harness, and its loader taken off', function (): void {
    $left = finProtectorHostLeft();

    expect($left['folder'])->toStartWith(sys_get_temp_dir().'/fin-protector-host-')
        ->and(file_exists($left['folder']))->toBeFalse()
        ->and(ClassLoader::getRegisteredLoaders())->not->toHaveKey($left['vendor']);
})->depends('it leaves a tree to the harness when a test does not remove it');

it('leaves the test application\'s own folders as they were, with no Policies folder', function (): void {
    $before = finProtectorHostListing(base_path('app'));

    $tree = HostTree::make();
    $model = $tree->model('Models\\Blog\\Post');
    $tree->resource($model, add: ['publish']);
    $tree->policy('Policies\\Blog\\PostPolicy', '<?php // written by hand');
    $tree->remove();

    expect(base_path())->toContain('testbench-core/laravel')
        ->and(file_exists(app_path('Policies')))->toBeFalse()
        ->and(finProtectorHostListing(base_path('app')))->toBe($before);
});

it('gives every tree a provider list and a provider folder of its own, so that no test reaches the skeleton\'s', function (): void {
    $skeleton = app()->getBootstrapProvidersPath();
    $before = is_file($skeleton) ? hash_file('sha256', $skeleton) : null;

    $tree = HostTree::make();
    $list = $tree->path('bootstrap/providers.php');
    $provider = $tree->root.'Providers\\ProtectorPolicyServiceProvider';

    // The list as a new Laravel application writes it: a use line and a short name.
    expect(is_dir($tree->path('app/Providers')))->toBeTrue()
        ->and(array_diff((array) scandir($tree->path('app/Providers')), ['.', '..']))->toBe([])
        ->and(file_get_contents($list))->toBe("<?php\n\nuse {$tree->root}Providers\\AppServiceProvider;\n\nreturn [\n    AppServiceProvider::class,\n];\n")
        ->and(require $list)->toBe([$tree->root.'Providers\\AppServiceProvider'])
        ->and($list)->not->toBe($skeleton)
        ->and($tree->providerClass())->toBe($provider);

    $layout = app(HostLayout::class);

    expect($layout->providersPath)->toBe($list)
        ->and($layout->providerClass())->toBe($provider)
        ->and($layout->providerFile())->toBe($tree->path('app/Providers/ProtectorPolicyServiceProvider.php'))
        ->and($layout->cachedProviders)->toBeNull()
        ->and($layout->loadedProviders)->toBe([])
        ->and($layout->configHides($provider))->toBeFalse()
        ->and($layout->loads($provider))->toBeFalse();

    // The list with a text of the test's own.
    expect($tree->providers("<?php\n\nreturn [\n    {$tree->root}Providers\\AppServiceProvider::class,\n];\n"))->toBe($list)
        ->and(file_get_contents($list))->toBe("<?php\n\nreturn [\n    {$tree->root}Providers\\AppServiceProvider::class,\n];\n")
        ->and(app(HostLayout::class)->providersPath)->toBe($list);

    // A provider file with a text of the test's own: the generator's by default, another by its name.
    expect($tree->provider('<?php // the provider'))->toBe($tree->path('app/Providers/ProtectorPolicyServiceProvider.php'))
        ->and(file_get_contents($tree->path('app/Providers/ProtectorPolicyServiceProvider.php')))->toBe('<?php // the provider')
        ->and($tree->provider('<?php // the host\'s own', 'AppServiceProvider'))->toBe($tree->path('app/Providers/AppServiceProvider.php'))
        ->and(file_get_contents($tree->path('app/Providers/AppServiceProvider.php')))->toBe('<?php // the host\'s own');

    // A cached config that does not list the generator's provider, then one that does.
    $tree->cachedConfig(listsProvider: false);

    expect(app(HostLayout::class)->cachedProviders)->toBe(['Illuminate\\Auth\\AuthServiceProvider', $tree->root.'Providers\\AppServiceProvider'])
        ->and(app(HostLayout::class)->configHides($provider))->toBeTrue()
        ->and(app(HostLayout::class)->providersPath)->toBe($list);

    $tree->cachedConfig(listsProvider: true);

    expect(app(HostLayout::class)->cachedProviders)->toBe(['Illuminate\\Auth\\AuthServiceProvider', $tree->root.'Providers\\AppServiceProvider', $provider])
        ->and(app(HostLayout::class)->configHides($provider))->toBeFalse();

    // The provider loaded by the application: what the tree was told before stays.
    $tree->loadedProvider();

    expect(app(HostLayout::class)->loadedProviders)->toBe([$provider])
        ->and(app(HostLayout::class)->loads($provider))->toBeTrue()
        ->and(app(HostLayout::class)->cachedProviders)->toHaveCount(3);

    // An app on the older layout: no list, and the layout names none. A list written later is named again.
    $tree->withoutProviders();

    expect(file_exists($list))->toBeFalse()
        ->and(app(HostLayout::class)->providersPath)->toBeNull()
        ->and(app(HostLayout::class)->basePath)->toBe($tree->path())
        ->and(app(HostLayout::class)->loads($provider))->toBeTrue();

    $tree->providers("<?php\n\nreturn [];\n");

    expect(app(HostLayout::class)->providersPath)->toBe($list);

    // The tree still takes its layout out of the container when it goes, and the skeleton's list is as it was.
    $tree->remove();

    expect(app(HostLayout::class)->basePath)->toBe(base_path())
        ->and(is_file($skeleton) ? hash_file('sha256', $skeleton) : null)->toBe($before);
});

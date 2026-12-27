<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use FinityLabs\FinProtector\Files\FileWriter;
use FinityLabs\FinProtector\FinProtectorServiceProvider;
use FinityLabs\FinProtector\Generator\HostLayout;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;

/**
 * The seam through which the generator learns where the host's files are.
 * A test that needs folders makes them under the system's temporary folder
 * and removes them after the test.
 */

/**
 * The folders the running test made, kept for the clean-up.
 *
 * @return ArrayObject<int, string>
 */
function finProtectorLayoutMade(): ArrayObject
{
    static $made;

    return $made ??= new ArrayObject;
}

/**
 * A project folder for one test, with an app folder and a vendor folder.
 */
function finProtectorLayoutRoot(): string
{
    $root = sys_get_temp_dir().'/fin-protector-host-'.bin2hex(random_bytes(6));

    mkdir($root.'/app', 0755, true);
    mkdir($root.'/vendor', 0755, true);

    finProtectorLayoutMade()->append($root);

    return $root;
}

/**
 * The layout of a project folder, with its own vendor folder unless others
 * are given.
 *
 * @param  list<string>|null  $vendorPaths
 */
function finProtectorLayoutFor(string $root, ?array $vendorPaths = null): HostLayout
{
    return new HostLayout(basePath: $root, appPath: $root.'/app', appNamespace: 'App\\', vendorPaths: $vendorPaths ?? [$root.'/vendor']);
}

/**
 * Makes a link, or skips the test where the system does not allow one.
 */
function finProtectorLayoutLink(string $leadsTo, string $link): void
{
    if (! function_exists('symlink') || ! @symlink($leadsTo, $link)) {
        test()->markTestSkipped('symlink() cannot be used here');
    }
}

/**
 * An application that is not booted and stands at a folder of the test: its
 * base path is that folder, and what it says of its namespace is Laravel's
 * own reading of the composer.json there.
 */
function finProtectorLayoutApplication(string $root, string $manifest): Application
{
    file_put_contents($root.'/composer.json', $manifest);

    return new class($root) extends Application
    {
        public function __construct(string $root)
        {
            $this->basePath = $root;
        }
    };
}

afterEach(function (): void {
    foreach (finProtectorLayoutMade()->exchangeArray([]) as $root) {
        (new Filesystem)->deleteDirectory($root);
    }
});

it('holds the four places it was given', function (): void {
    $layout = new HostLayout(basePath: '/srv/shop', appPath: '/srv/shop/app', appNamespace: null, vendorPaths: ['/srv/shop/vendor', '/srv/shared/vendor']);

    expect($layout->basePath)->toBe('/srv/shop')
        ->and($layout->appPath)->toBe('/srv/shop/app')
        ->and($layout->appNamespace)->toBeNull()
        ->and($layout->vendorPaths)->toBe(['/srv/shop/vendor', '/srv/shared/vendor'])
        ->and((new ReflectionClass(HostLayout::class))->isFinal())->toBeTrue();
});

it('gives a path from the project root with no leading slash, and a path outside the root as it is', function (string $base, string $path, string $relative): void {
    expect((new HostLayout(basePath: $base, appPath: '/srv/shop/app', appNamespace: 'App\\', vendorPaths: ['/srv/shop/vendor']))->relative($path))->toBe($relative);
})->with([
    'a file of the app' => ['/srv/shop', '/srv/shop/app/Policies/PostPolicy.php', 'app/Policies/PostPolicy.php'],
    'a file at the root' => ['/srv/shop', '/srv/shop/composer.json', 'composer.json'],
    'a root written with a slash at its end' => ['/srv/shop/', '/srv/shop/app/Policies/PostPolicy.php', 'app/Policies/PostPolicy.php'],
    'a path with dots in it' => ['/srv/shop', '/srv/shop/app/Models/../Policies/./PostPolicy.php', 'app/Policies/PostPolicy.php'],
    'a path outside the root' => ['/srv/shop', '/srv/other/app/Policies/PostPolicy.php', '/srv/other/app/Policies/PostPolicy.php'],
    'a folder beside the root that begins with the same letters' => ['/srv/shop', '/srv/shop-old/app/Policies/PostPolicy.php', '/srv/shop-old/app/Policies/PostPolicy.php'],
    'a path that leaves the root through dots' => ['/srv/shop', '/srv/shop/../other/PostPolicy.php', '/srv/shop/../other/PostPolicy.php'],
    'the root itself' => ['/srv/shop', '/srv/shop', '/srv/shop'],
]);

it('gives a path from the project root where the root is reached through a link and the path is the real one', function (): void {
    $root = finProtectorLayoutRoot();
    $holder = finProtectorLayoutRoot();
    finProtectorLayoutLink($root, $holder.'/current');

    expect(finProtectorLayoutFor($holder.'/current')->relative($root.'/app/Policies/PostPolicy.php'))->toBe('app/Policies/PostPolicy.php')
        ->and(finProtectorLayoutFor($root)->relative($holder.'/current/app/Policies/PostPolicy.php'))->toBe('app/Policies/PostPolicy.php')
        ->and(finProtectorLayoutFor($root)->relative($holder.'/app/Policies/PostPolicy.php'))->toBe($holder.'/app/Policies/PostPolicy.php');
});

it('says where a path really is: links followed as far as the path is there, the rest added, dots folded', function (): void {
    $root = finProtectorLayoutRoot();
    $outside = finProtectorLayoutRoot();
    mkdir($outside.'/app/Policies');
    file_put_contents($outside.'/app/Policies/PostPolicy.php', "<?php\n");
    finProtectorLayoutLink($outside.'/app', $root.'/app/Linked');
    $layout = finProtectorLayoutFor($root);

    expect($layout->real($root.'/app'))->toBe($root.'/app')
        ->and($layout->real($root.'/app/'))->toBe($root.'/app')
        ->and($layout->real($root.'/app/Linked/Policies/PostPolicy.php'))->toBe($outside.'/app/Policies/PostPolicy.php')
        ->and($layout->real($root.'/app/Linked/Policies/Blog/CommentPolicy.php'))->toBe($outside.'/app/Policies/Blog/CommentPolicy.php')
        ->and($layout->real($root.'/app/Linked/../composer.json'))->toBe($outside.'/composer.json')
        ->and($layout->real($root.'/app/New/Policies/PostPolicy.php'))->toBe($root.'/app/New/Policies/PostPolicy.php')
        ->and($layout->real($root.'/app/New/../Policies/./PostPolicy.php'))->toBe($root.'/app/Policies/PostPolicy.php')
        ->and($layout->real($root.'/app/New/../../../'.basename($outside).'/x.php'))->toBe($outside.'/x.php');
});

it('says whether a path is under a vendor folder, also for a file that is not there yet', function (): void {
    $root = finProtectorLayoutRoot();
    $elsewhere = finProtectorLayoutRoot();
    mkdir($root.'/vendor/acme/audit/src', 0755, true);
    mkdir($root.'/vendor-tools');
    $layout = finProtectorLayoutFor($root, [$root.'/vendor', $root.'/modules/installed', $elsewhere.'/vendor/']);

    expect($layout->inVendor($root.'/vendor/acme/audit/src/Policies/EntryPolicy.php'))->toBeTrue()
        ->and($layout->inVendor($root.'/vendor/acme/audit/src'))->toBeTrue()
        ->and($layout->inVendor($root.'/vendor'))->toBeTrue()
        ->and($layout->inVendor($root.'/modules/installed/acme/audit/src/Policies/EntryPolicy.php'))->toBeTrue()
        ->and($layout->inVendor($elsewhere.'/vendor/acme/audit/src/Policies/EntryPolicy.php'))->toBeTrue()
        ->and($layout->inVendor($root.'/app/../vendor/acme/audit/EntryPolicy.php'))->toBeTrue()
        ->and($layout->inVendor($root.'/vendor-tools/Policies/PostPolicy.php'))->toBeFalse()
        ->and($layout->inVendor($root.'/vendor-tools'))->toBeFalse()
        ->and($layout->inVendor($root.'/modules/installed-later/PostPolicy.php'))->toBeFalse()
        ->and($layout->inVendor($root.'/app/Policies/PostPolicy.php'))->toBeFalse()
        ->and($layout->inVendor($root.'/app/vendor/PostPolicy.php'))->toBeFalse()
        ->and($layout->inVendor($root.'/vendor/../app/Policies/PostPolicy.php'))->toBeFalse()
        ->and($layout->inVendor($root))->toBeFalse();
});

it('calls nothing a vendor path for a layout that names no vendor folder, or an empty one', function (array $vendorPaths): void {
    $root = finProtectorLayoutRoot();

    expect(finProtectorLayoutFor($root, $vendorPaths)->inVendor($root.'/vendor/acme/audit/EntryPolicy.php'))->toBeFalse()
        ->and(finProtectorLayoutFor($root, $vendorPaths)->inVendor('app/Policies/PostPolicy.php'))->toBeFalse();
})->with([
    'no vendor folder' => [[]],
    'an empty name' => [['']],
]);

it('sees a vendor folder behind a link, from either side', function (): void {
    $root = finProtectorLayoutRoot();
    mkdir($root.'/vendor/acme/audit/src', 0755, true);
    mkdir($root.'/packages/billing/src', 0755, true);
    finProtectorLayoutLink($root.'/vendor/acme/audit/src', $root.'/app/Audit');
    finProtectorLayoutLink($root.'/packages/billing', $root.'/vendor/acme/billing');
    $layout = finProtectorLayoutFor($root);

    expect($layout->inVendor($root.'/app/Audit/Policies/EntryPolicy.php'))->toBeTrue()
        ->and($layout->inVendor($root.'/vendor/acme/billing/src/Policies/InvoicePolicy.php'))->toBeTrue()
        ->and($layout->inVendor($root.'/packages/billing/src/Policies/InvoicePolicy.php'))->toBeFalse();
});

it('sees a vendor folder that is itself a link to another place', function (): void {
    $root = finProtectorLayoutRoot();
    $store = finProtectorLayoutRoot();
    rmdir($root.'/vendor');
    finProtectorLayoutLink($store.'/vendor', $root.'/vendor');
    $layout = finProtectorLayoutFor($root);

    expect($layout->inVendor($store.'/vendor/acme/audit/EntryPolicy.php'))->toBeTrue()
        ->and($layout->inVendor($root.'/vendor/acme/audit/EntryPolicy.php'))->toBeTrue()
        ->and($layout->inVendor($store.'/app/Policies/PostPolicy.php'))->toBeFalse();
});

it('says whether a path is inside the project by where it really is', function (): void {
    $root = finProtectorLayoutRoot();
    $outside = finProtectorLayoutRoot();
    finProtectorLayoutLink($outside.'/app', $root.'/app/Linked');
    finProtectorLayoutLink($root.'/app', $outside.'/back');
    $layout = finProtectorLayoutFor($root);

    expect($layout->inProject($root.'/app/Policies/PostPolicy.php'))->toBeTrue()
        ->and($layout->inProject($root.'/app/New/Deep/PostPolicy.php'))->toBeTrue()
        ->and($layout->inProject($root.'/vendor/acme/audit/EntryPolicy.php'))->toBeTrue()
        ->and($layout->inProject($root))->toBeTrue()
        ->and($layout->inProject($outside.'/back/Policies/PostPolicy.php'))->toBeTrue()
        ->and($layout->inProject($outside.'/app/Policies/PostPolicy.php'))->toBeFalse()
        ->and($layout->inProject($root.'-old/app/Policies/PostPolicy.php'))->toBeFalse()
        ->and($layout->inProject(dirname($root)))->toBeFalse()
        ->and($layout->inProject($root.'/app/Linked/Policies/PostPolicy.php'))->toBeFalse()
        ->and($layout->inProject($root.'/app/../../'.basename($outside).'/app/PostPolicy.php'))->toBeFalse()
        ->and($layout->inProject($root.'/app/New/../../../'.basename($outside).'/app/PostPolicy.php'))->toBeFalse();
});

it('reads the root, the app folder, the namespace and the vendor folders from the application', function (): void {
    $layout = HostLayout::fromApplication(app());
    $loaders = array_map('strval', array_keys(ClassLoader::getRegisteredLoaders()));

    expect($layout->basePath)->toBe(base_path())
        ->and($layout->appPath)->toBe(app_path())
        ->and($layout->appNamespace)->toBe(app()->getNamespace())
        ->and($layout->appNamespace)->toEndWith('\\')
        ->and($loaders)->not->toBe([])
        ->and(array_values(array_diff($loaders, $layout->vendorPaths)))->toBe([])
        ->and($layout->vendorPaths)->toContain(base_path('vendor'))
        ->and($layout->vendorPaths)->toBe(array_values(array_unique($layout->vendorPaths)))
        ->and(count($layout->vendorPaths))->toBe(count(array_unique([...$loaders, base_path('vendor')])));
});

it('names a vendor folder once, however often and however it is written', function (): void {
    $root = finProtectorLayoutRoot();
    $twice = new ClassLoader($root.'/app/../vendor/');
    $twice->register();

    try {
        $layout = HostLayout::fromApplication(finProtectorLayoutApplication($root, '{}'));
    } finally {
        $twice->unregister();
    }

    expect($layout->basePath)->toBe($root)
        ->and($layout->appPath)->toBe($root.'/app')
        ->and(array_values(array_filter($layout->vendorPaths, fn (string $folder): bool => str_starts_with($folder, $root))))->toBe([$root.'/app/../vendor/']);
});

it('has no namespace for an application whose composer.json maps nothing to the app folder', function (string $manifest, ?string $namespace): void {
    $root = finProtectorLayoutRoot();

    expect(HostLayout::fromApplication(finProtectorLayoutApplication($root, $manifest))->appNamespace)->toBe($namespace);
})->with([
    'a namespace mapped to the app folder' => ['{"autoload": {"psr-4": {"Acme\\\\Shop\\\\": "app/"}}}', 'Acme\\Shop\\'],
    'a namespace mapped to another folder only' => ['{"autoload": {"psr-4": {"Acme\\\\Shop\\\\": "src/"}}}', null],
    'no autoload section' => ['{}', null],
    'a file that is no JSON' => ['{', null],
]);

it('has no namespace for an application with no composer.json, and throws nothing', function (): void {
    $root = finProtectorLayoutRoot();
    $application = finProtectorLayoutApplication($root, '{}');
    unlink($root.'/composer.json');

    expect(HostLayout::fromApplication($application)->appNamespace)->toBeNull();
});

it('is bound in the container from the application, once for a request or a job', function (): void {
    $layout = app(HostLayout::class);

    expect($layout)->toBeInstanceOf(HostLayout::class)
        ->and($layout->basePath)->toBe(base_path())
        ->and($layout->appPath)->toBe(app_path())
        ->and($layout->vendorPaths)->toBe(HostLayout::fromApplication(app())->vendorPaths)
        ->and(app(HostLayout::class))->toBe($layout);

    app()->forgetScopedInstances();

    expect(app(HostLayout::class))->not->toBe($layout);
});

it('can be replaced by a test with a layout of its own, which the writer then follows', function (): void {
    $root = finProtectorLayoutRoot();
    $layout = finProtectorLayoutFor($root);
    $text = "<?php\n\nnamespace App\\Policies;\n\nclass PostPolicy\n{\n}\n";

    app()->instance(HostLayout::class, $layout);

    expect(app(HostLayout::class))->toBe($layout)
        ->and(app(FileWriter::class)->write($root.'/app/Policies/PostPolicy.php', $text))->toBeNull()
        ->and(file_get_contents($root.'/app/Policies/PostPolicy.php'))->toBe($text)
        ->and(app(FileWriter::class)->write($root.'/vendor/acme/audit/EntryPolicy.php', $text))->toBe('the target is under a vendor folder');
});

// ---- the provider list, the cached config, the loaded providers -----------------------------------------------------

it('gives the path of the provider list and null where the app has none', function (): void {
    $root = finProtectorLayoutRoot();
    $application = finProtectorLayoutApplication($root, '{}');
    $application->useBootstrapPath($root.'/bootstrap');

    // An app on the older layout: no bootstrap folder at all, then a bootstrap folder with no list.
    expect(HostLayout::fromApplication($application)->providersPath)->toBeNull();

    mkdir($root.'/bootstrap');

    expect(HostLayout::fromApplication($application)->providersPath)->toBeNull();

    file_put_contents($root.'/bootstrap/providers.php', "<?php\n\nreturn [];\n");

    expect(HostLayout::fromApplication($application)->providersPath)->toBe($root.'/bootstrap/providers.php')
        // A layout made by hand names none unless it is given one.
        ->and(finProtectorLayoutFor($root)->providersPath)->toBeNull()
        ->and((new HostLayout(basePath: $root, appPath: $root.'/app', appNamespace: 'App\\', vendorPaths: [], providersPath: $root.'/lists/providers.php'))->providersPath)->toBe($root.'/lists/providers.php');
});

it('says that a cached config hides a provider it does not list, hides none it lists, hides none the application has loaded all the same, and that a config that is not cached hides none', function (): void {
    $provider = 'App\\Providers\\ProtectorPolicyServiceProvider';
    $layout = static fn (?array $cached, array $loaded = []): HostLayout => new HostLayout(
        basePath: '/srv/shop',
        appPath: '/srv/shop/app',
        appNamespace: 'App\\',
        vendorPaths: ['/srv/shop/vendor'],
        cachedProviders: $cached,
        loadedProviders: $loaded,
    );

    $others = ['Illuminate\\Auth\\AuthServiceProvider', 'App\\Providers\\AppServiceProvider'];

    expect($layout(null)->cachedProviders)->toBeNull()
        ->and($layout($others)->cachedProviders)->toBe($others)
        // Not cached: nothing is hidden, listed or not.
        ->and($layout(null)->configHides($provider))->toBeFalse()
        // Cached, and the list lacks the provider: Laravel never reads bootstrap/providers.php, so the provider is not registered.
        ->and($layout($others)->configHides($provider))->toBeTrue()
        ->and($layout([])->configHides($provider))->toBeTrue()
        // Cached, and the list holds it, in any case and with or without a leading backslash.
        ->and($layout([...$others, $provider])->configHides($provider))->toBeFalse()
        ->and($layout([...$others, '\\'.strtolower($provider)])->configHides($provider))->toBeFalse()
        ->and($layout([...$others, $provider])->configHides('\\'.strtoupper($provider)))->toBeFalse()
        // Another class that only begins or ends the same is not the provider.
        ->and($layout([...$others, $provider.'Two', 'My'.$provider])->configHides($provider))->toBeTrue()
        // Cached, not listed, and loaded all the same, because another provider registers it: it is in force whatever the cached list says.
        ->and($layout($others, [$provider])->configHides($provider))->toBeFalse()
        ->and($layout($others, ['\\'.strtolower($provider)])->configHides($provider))->toBeFalse()
        ->and($layout($others, ['App\\Providers\\AppServiceProvider'])->configHides($provider))->toBeTrue();
});

it('gives the provider\'s class in the app\'s namespace and its file under the app folder, and neither where Composer maps nothing to the app folder', function (): void {
    $layout = new HostLayout(basePath: '/srv/shop', appPath: '/srv/shop/source', appNamespace: 'Acme\\Shop\\', vendorPaths: ['/srv/shop/vendor']);
    $unmapped = new HostLayout(basePath: '/srv/shop', appPath: '/srv/shop/app', appNamespace: null, vendorPaths: ['/srv/shop/vendor']);

    expect($layout->providerClass())->toBe('Acme\\Shop\\Providers\\ProtectorPolicyServiceProvider')
        ->and($layout->providerFile())->toBe('/srv/shop/source/Providers/ProtectorPolicyServiceProvider.php')
        ->and(finProtectorLayoutFor('/srv/shop/')->providerClass())->toBe('App\\Providers\\ProtectorPolicyServiceProvider')
        ->and((new HostLayout(basePath: '/srv/shop', appPath: '/srv/shop/app/', appNamespace: 'App', vendorPaths: []))->providerClass())->toBe('App\\Providers\\ProtectorPolicyServiceProvider')
        ->and((new HostLayout(basePath: '/srv/shop', appPath: '/srv/shop/app/', appNamespace: 'App', vendorPaths: []))->providerFile())->toBe('/srv/shop/app/Providers/ProtectorPolicyServiceProvider.php')
        ->and($unmapped->providerClass())->toBeNull()
        ->and($unmapped->providerFile())->toBeNull();
});

it('reads the list\'s path and the cached config from the application, and nowhere else', function (): void {
    $skeleton = app()->getBootstrapProvidersPath();
    $before = is_file($skeleton) ? hash_file('sha256', $skeleton) : null;

    $layout = HostLayout::fromApplication(app());

    // The test application's own list, in Testbench's skeleton: read as a path, and left as it is.
    expect($layout->providersPath)->toBe(is_file($skeleton) ? $skeleton : null)
        ->and($skeleton)->toContain('testbench-core/laravel')
        ->and(is_file($skeleton) ? hash_file('sha256', $skeleton) : null)->toBe($before)
        // The test application's config is not cached.
        ->and(app()->configurationIsCached())->toBeFalse()
        ->and($layout->cachedProviders)->toBeNull();

    // An application whose config is cached: the layout holds the providers the cached config lists, as they stand there.
    $root = finProtectorLayoutRoot();
    $application = finProtectorLayoutApplication($root, '{}');
    $application->useBootstrapPath($root.'/bootstrap');
    $application->instance('config', new Repository(['app' => ['providers' => ['Illuminate\\Auth\\AuthServiceProvider', 'App\\Providers\\AppServiceProvider', 7]]]));

    mkdir($root.'/bootstrap/cache', 0755, true);

    expect(HostLayout::fromApplication($application)->cachedProviders)->toBeNull();

    file_put_contents($root.'/bootstrap/cache/config.php', "<?php\n\nreturn [];\n");

    $cached = HostLayout::fromApplication(finProtectorLayoutApplication($root, '{}')->useBootstrapPath($root.'/bootstrap'));

    // A cached config and no config to read: an empty list, and nothing thrown.
    expect($cached->cachedProviders)->toBe([]);

    $withConfig = finProtectorLayoutApplication($root, '{}');
    $withConfig->useBootstrapPath($root.'/bootstrap');
    $withConfig->instance('config', new Repository(['app' => ['providers' => ['Illuminate\\Auth\\AuthServiceProvider', 'App\\Providers\\AppServiceProvider', 7]]]));

    expect(HostLayout::fromApplication($withConfig)->cachedProviders)->toBe(['Illuminate\\Auth\\AuthServiceProvider', 'App\\Providers\\AppServiceProvider']);

    // Nowhere else: no other file of the package asks the application for the list, the cached config or the loaded providers.
    $source = dirname((string) (new ReflectionClass(HostLayout::class))->getFileName(), 2);
    $asking = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php' && preg_match('/getBootstrapProvidersPath|configurationIsCached|getLoadedProviders/', (string) file_get_contents($file->getPathname())) === 1) {
            $asking[] = substr($file->getPathname(), strlen($source) + 1);
        }
    }

    expect($asking)->toBe(['Generator/HostLayout.php']);
});

it('says which providers the application has loaded', function (): void {
    $layout = HostLayout::fromApplication(app());
    $own = FinProtectorServiceProvider::class;

    expect($layout->loadedProviders)->toContain($own)
        ->and($layout->loadedProviders)->toBe(array_keys(app()->getLoadedProviders()))
        ->and($layout->loads($own))->toBeTrue()
        ->and($layout->loads('\\'.$own))->toBeTrue()
        ->and($layout->loads(strtolower($own)))->toBeTrue()
        ->and($layout->loads('\\'.strtoupper($own)))->toBeTrue()
        // A class the application never registered, and one that only begins like one it did.
        ->and($layout->loads('App\\Providers\\ProtectorPolicyServiceProvider'))->toBeFalse()
        ->and($layout->loads($own.'Two'))->toBeFalse()
        ->and($layout->loads(''))->toBeFalse()
        // A layout made by hand has loaded none unless it is told.
        ->and(finProtectorLayoutFor('/srv/shop')->loadedProviders)->toBe([])
        ->and(finProtectorLayoutFor('/srv/shop')->loads($own))->toBeFalse()
        // An application that was never booted has loaded none, and nothing is thrown.
        ->and(HostLayout::fromApplication(finProtectorLayoutApplication(finProtectorLayoutRoot(), '{}'))->loadedProviders)->toBe([]);
});

<?php

declare(strict_types=1);

use Acme\Audit\Models\Entry;
use Acme\Audit\Resources\Entries\EntryResource;
use Composer\Autoload\ClassLoader;
use Filament\Pages\Dashboard;
use FinityLabs\FinProtector\Registry\PackageLocator;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Models\Media;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use Spatie\Permission\Models\Role;

/**
 * Runs $callback with one more vendor directory in Composer's map: a scratch
 * folder under the system's temporary one, built for this call. Every path
 * is written from that folder. The locator only asks whether a file is
 * there, so the files hold no class. The loader is taken out and the folder
 * removed whatever the callback does, and the test is skipped where a link
 * cannot be made.
 *
 * @template TReturn
 *
 * @param  list<string>  $files  the class files to write
 * @param  array<string, list<string>>  $prefixes  prefix => the folders it maps, in the map's order
 * @param  Closure(): TReturn  $callback
 * @param  array<string, string>  $links  link => the folder it leads to
 *
 * @return TReturn
 */
function finProtectorWithVendorDirectory(array $files, array $prefixes, Closure $callback, array $links = []): mixed
{
    $disk = new Filesystem;
    $scratch = sys_get_temp_dir().'/fin-protector-'.bin2hex(random_bytes(6));
    $loader = new ClassLoader($scratch.'/vendor');

    try {
        foreach ($files as $file) {
            $disk->ensureDirectoryExists(dirname($scratch.'/'.$file));
            $disk->put($scratch.'/'.$file, '<?php'.PHP_EOL);
        }

        foreach ($links as $link => $target) {
            $disk->ensureDirectoryExists(dirname($scratch.'/'.$link));

            if (! function_exists('symlink') || ! @symlink($scratch.'/'.$target, $scratch.'/'.$link)) {
                test()->markTestSkipped('symlink() cannot be used here');
            }
        }

        foreach ($prefixes as $prefix => $folders) {
            $loader->addPsr4($prefix, array_map(fn (string $folder): string => $scratch.'/'.$folder, $folders));
        }

        $loader->register();

        return $callback();
    } finally {
        $loader->unregister();
        $disk->deleteDirectory($scratch);
    }
}

it('tells the package of a class from Composer\'s map', function (string $class, ?string $package, ?string $root): void {
    expect((new PackageLocator)->locate($class))->toBe(['package' => $package, 'root' => $root]);
})->with([
    'a class of the package under test, which is the root package here' => [Post::class, null, 'FinityLabs\\FinProtector\\Tests\\'],
    'a class under the second vendor directory' => [Entry::class, 'acme/audit', 'Acme\\Audit\\'],
    'a class of a real dependency' => [Role::class, 'spatie/laravel-permission', 'Spatie\\Permission\\'],
    'a class under a prefix several folders share' => [Dashboard::class, 'filament/filament', 'Filament\\'],
    'a class loaded from a class map' => [TestCase::class, 'phpunit/phpunit', null],
    'a name that is no class' => ['Nowhere\\Ghost', null, null],
    'a name with a leading backslash' => ['\\'.Entry::class, 'acme/audit', 'Acme\\Audit\\'],
]);

it('names a package reached through a symlink by the path in Composer\'s map, not by where the link leads', function (): void {
    $located = finProtectorWithVendorDirectory(
        files: ['elsewhere/linked/src/Thing.php'],
        prefixes: ['Acme\\Linked\\' => ['vendor/acme/linked/src']],
        callback: fn (): array => (new PackageLocator)->locate('Acme\\Linked\\Thing'),
        links: ['vendor/acme/linked' => 'elsewhere/linked'],
    );

    expect($located)->toBe(['package' => 'acme/linked', 'root' => 'Acme\\Linked\\']);
});

it('lets the longest prefix that holds the file win, wherever it stands in the map', function (array $prefixes): void {
    $located = finProtectorWithVendorDirectory(
        files: ['vendor/globex/framework/src/Billing/Invoice.php', 'vendor/globex/billing/src/Invoice.php'],
        prefixes: $prefixes,
        callback: fn (): array => (new PackageLocator)->locate('Globex\\Billing\\Invoice'),
    );

    expect($located)->toBe(['package' => 'globex/billing', 'root' => 'Globex\\Billing\\']);
})->with([
    'the longer prefix first' => [['Globex\\Billing\\' => ['vendor/globex/billing/src'], 'Globex\\' => ['vendor/globex/framework/src']]],
    'the longer prefix last' => [['Globex\\' => ['vendor/globex/framework/src'], 'Globex\\Billing\\' => ['vendor/globex/billing/src']]],
]);

it('places a class under a prefix several packages map by the folder that holds its file', function (): void {
    $located = finProtectorWithVendorDirectory(
        files: ['vendor/initech/contracts/src/Clock.php', 'vendor/initech/clock/src/SystemClock.php'],
        prefixes: ['Initech\\Clock\\' => ['vendor/initech/contracts/src', 'vendor/initech/clock/src']],
        callback: fn (): array => [(new PackageLocator)->locate('Initech\\Clock\\Clock'), (new PackageLocator)->locate('Initech\\Clock\\SystemClock')],
    );

    expect($located)->toBe([
        ['package' => 'initech/contracts', 'root' => 'Initech\\Clock\\'],
        ['package' => 'initech/clock', 'root' => 'Initech\\Clock\\'],
    ]);
});

it('gives the package\'s name without the vendor part, and null for a class of the app', function (): void {
    $locator = new PackageLocator;

    expect($locator->packageOf(EntryResource::class))->toBe('audit')
        ->and($locator->packageOf(Role::class))->toBe('laravel-permission')
        ->and($locator->packageOf(Post::class))->toBeNull()
        ->and($locator->packageOf(Media::class))->toBeNull()
        ->and($locator->packageOf('Nowhere\\Ghost'))->toBeNull();
});

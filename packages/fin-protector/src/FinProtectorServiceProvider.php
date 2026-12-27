<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Facades\FilamentAsset;
use FinityLabs\FinProtector\Commands\CheckCommand;
use FinityLabs\FinProtector\Commands\GenerateCommand;
use FinityLabs\FinProtector\Commands\PolicyStateCommand;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use Illuminate\Foundation\Application;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class FinProtectorServiceProvider extends PackageServiceProvider
{
    public static string $name = 'fin-protector';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile()
            ->hasViews()
            ->hasTranslations()
            ->hasCommands([GenerateCommand::class, PolicyStateCommand::class, CheckCommand::class]);
    }

    public function packageRegistered(): void
    {
        // Scoped, never a singleton: a registry holds text in one language and must not outlive its request or job.
        $this->app->scoped(PermissionRegistry::class);
        $this->app->scoped(PermissionTree::class);

        // The generator learns where the host's files are from this binding alone, so a test can put a layout of its own in its place.
        $this->app->scoped(HostLayout::class, static fn (Application $app): HostLayout => HostLayout::fromApplication($app));
    }

    public function packageBooted(): void
    {
        // The file holds the editor's code and no data. filament:assets copies it to public/js/finity-labs/fin-protector/components.
        FilamentAsset::register([
            AlpineComponent::make('permissions-field', __DIR__.'/../resources/js/components/permissions-field.js'),
        ], 'finity-labs/fin-protector');
    }
}

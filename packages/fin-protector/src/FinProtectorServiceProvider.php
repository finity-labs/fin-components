<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Facades\FilamentAsset;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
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
            ->hasTranslations();
    }

    public function packageRegistered(): void
    {
        // Scoped, never a singleton: a registry holds text in one language and must not outlive its request or job.
        $this->app->scoped(PermissionRegistry::class);
        $this->app->scoped(PermissionTree::class);
    }

    public function packageBooted(): void
    {
        // The file holds the editor's code and no data. filament:assets copies it to public/js/finity-labs/fin-protector/components.
        FilamentAsset::register([
            AlpineComponent::make('permissions-field', __DIR__.'/../resources/js/components/permissions-field.js'),
        ], 'finity-labs/fin-protector');
    }
}

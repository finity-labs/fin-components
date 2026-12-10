<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector;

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
            ->hasConfigFile();
    }

    public function packageRegistered(): void
    {
        // Scoped, never a singleton: a registry holds text in one language and must not outlive its request or job.
        $this->app->scoped(PermissionRegistry::class);
    }
}

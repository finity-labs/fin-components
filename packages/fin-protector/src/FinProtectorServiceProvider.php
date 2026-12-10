<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector;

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
}

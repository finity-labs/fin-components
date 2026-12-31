<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Facades\FilamentAsset;
use FinityLabs\FinProtector\Commands\CheckCommand;
use FinityLabs\FinProtector\Commands\GenerateCommand;
use FinityLabs\FinProtector\Commands\PolicyStateCommand;
use FinityLabs\FinProtector\Commands\SuperAdminCommand;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Registry\KeyResolver;
use FinityLabs\FinProtector\Registry\PanelAccess;
use FinityLabs\FinProtector\Registry\PanelAccessInspector;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Roles\SuperAdmin;
use Illuminate\Contracts\Auth\Access\Gate;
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
            ->hasCommands([GenerateCommand::class, PolicyStateCommand::class, CheckCommand::class, SuperAdminCommand::class]);
    }

    public function packageRegistered(): void
    {
        // Scoped, never a singleton: a registry holds text in one language and must not outlive its request or job.
        $this->app->scoped(PermissionRegistry::class);
        $this->app->scoped(PermissionTree::class);

        // The keys one class was given are kept for one request or job too. A worker would otherwise answer the next one from the last one's.
        $this->app->scoped(KeyResolver::class);
        $this->app->scoped(PanelAccess::class);
        $this->app->scoped(PanelAccessInspector::class);

        // The generator learns where the host's files are from this binding alone, so a test can put a layout of its own in its place.
        $this->app->scoped(HostLayout::class, static fn (Application $app): HostLayout => HostLayout::fromApplication($app));

        // It says yes or nothing, and nobody is a super admin until the config names a role. It is put there before any provider boots, so a rule an app adds in its own provider comes after it, whether in register() or in boot(), and cannot lock a super admin out.
        $this->callAfterResolving(Gate::class, static function (Gate $gate): void {
            $gate->before(static fn (object $user): ?bool => SuperAdmin::holds($user) ? true : null);
        });
    }

    public function packageBooted(): void
    {
        // The file holds the editor's code and no data. filament:assets copies it to public/js/finity-labs/fin-protector/components.
        FilamentAsset::register([
            AlpineComponent::make('permissions-field', __DIR__.'/../resources/js/components/permissions-field.js'),
        ], 'finity-labs/fin-protector');
    }
}

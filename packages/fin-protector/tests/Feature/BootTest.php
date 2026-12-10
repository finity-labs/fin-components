<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\FinProtectorServiceProvider;
use Illuminate\Support\ServiceProvider;

it('registers the service provider and merges the config', function (): void {
    expect(app()->getProviders(FinProtectorServiceProvider::class))->not->toBeEmpty()
        ->and(config('fin-protector'))->toBeArray();
});

it('offers the config file for publishing under its own tag', function (): void {
    $paths = ServiceProvider::pathsToPublish(FinProtectorServiceProvider::class, 'fin-protector-config');

    expect($paths)->toHaveCount(1)
        ->and(realpath(array_key_first($paths)))->toBe(realpath(dirname(__DIR__, 2).'/config/fin-protector.php'))
        ->and(array_values($paths)[0])->toBe(config_path('fin-protector.php'));
});

it('registers the plugin on the panel', function (): void {
    $panel = Filament::getPanel('admin');

    expect($panel->hasPlugin(FinProtectorPlugin::ID))->toBeTrue()
        ->and($panel->getPlugin(FinProtectorPlugin::ID))->toBeInstanceOf(FinProtectorPlugin::class);
});

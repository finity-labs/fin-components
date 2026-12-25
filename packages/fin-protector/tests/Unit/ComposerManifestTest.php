<?php

declare(strict_types=1);

/**
 * Pins what the manifest promises: the description, the runtime and dev
 * constraints, the branch alias, the three scripts, and that no sibling
 * package or path repository has crept in. Single keys only. The lowest-deps
 * CI job writes config.audit into composer.json before the suite runs, so the
 * config block and the file as a whole are never compared.
 *
 * The description is pinned because the README and the mirror's description
 * on GitHub carry the same words, and a release must not change one without
 * the others. It says nothing of policies: that half comes back with the
 * release that ships the policy generator.
 *
 * @return array<string, mixed>
 */
function finProtectorComposerJson(): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, 512, JSON_THROW_ON_ERROR);
}

it('describes the package as the README and the mirror do', function (): void {
    expect(finProtectorComposerJson()['description'] ?? null)
        ->toBe('Roles and permissions for Filament, declared on the resource, with a grouped role editor');
});

it('pins the runtime constraint for :dataset', function (string $package, string $constraint): void {
    expect(finProtectorComposerJson()['require'][$package] ?? null)->toBe($constraint);
})->with([
    'php' => ['php', '^8.2'],
    'ext-tokenizer' => ['ext-tokenizer', '*'],
    'filament/filament' => ['filament/filament', '^5.12.1'],
    'illuminate/contracts' => ['illuminate/contracts', '^12.0|^13.0'],
    'spatie/laravel-package-tools' => ['spatie/laravel-package-tools', '^1.92'],
    'spatie/laravel-permission' => ['spatie/laravel-permission', '^6.12|^7.0|^8.0'],
]);

it('pins the dev constraint for :dataset', function (string $package, string $constraint): void {
    expect(finProtectorComposerJson()['require-dev'][$package] ?? null)->toBe($constraint);
})->with([
    'larastan/larastan' => ['larastan/larastan', '^3.0'],
    'laravel/pint' => ['laravel/pint', '^1.0'],
    'orchestra/testbench' => ['orchestra/testbench', '^10.0|^11.0'],
    'pestphp/pest' => ['pestphp/pest', '^3.7|^4.0'],
    'pestphp/pest-plugin-laravel' => ['pestphp/pest-plugin-laravel', '^3.1|^4.0'],
]);

it('aliases dev-main to 0.1.x-dev', function (): void {
    expect(finProtectorComposerJson()['extra']['branch-alias']['dev-main'] ?? null)->toBe('0.1.x-dev');
});

it('defines the three scripts and no others', function (): void {
    expect(finProtectorComposerJson()['scripts'] ?? null)->toBe([
        'test' => 'vendor/bin/pest',
        'analyse' => 'vendor/bin/phpstan analyse',
        'format' => 'vendor/bin/pint',
    ]);
});

it('requires no sibling package and declares no path repository', function (): void {
    $composer = finProtectorComposerJson();

    $packages = array_merge(array_keys($composer['require'] ?? []), array_keys($composer['require-dev'] ?? []));

    expect(array_values(array_filter($packages, fn (string $name): bool => str_starts_with($name, 'finity-labs/'))))->toBe([])
        ->and($composer)->not->toHaveKey('repositories');
});

it('leaves out the Livewire test plugin, which cannot install on PHP 8.2 with Livewire 4', function (): void {
    // Joined at run time, so a raw-text search of tests for the plugin's
    // name finds only a real use of it.
    expect(finProtectorComposerJson()['require-dev'] ?? [])->not->toHaveKey('pestphp/pest-plugin-'.'livewire');
});

it('lets a host discover the service provider', function (): void {
    expect(finProtectorComposerJson()['extra']['laravel']['providers'] ?? null)
        ->toBe(['FinityLabs\\FinProtector\\FinProtectorServiceProvider']);
});

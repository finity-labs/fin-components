<?php

declare(strict_types=1);

/**
 * The config file as the package ships it, read straight from disk.
 *
 * @return array<string, mixed>
 */
function finProtectorShippedConfig(): array
{
    return require dirname(__DIR__, 2).'/config/fin-protector.php';
}

it('ships the twelve keys this version reads, with the six basic abilities as the default and the editor drawing the matrix with Filament\'s spacing', function (): void {
    $shipped = finProtectorShippedConfig();

    expect(array_keys($shipped))->toBe(['default_abilities', 'exclude', 'exclude_panels', 'panels', 'custom', 'overrides', 'keys', 'ability_labels', 'resolvers', 'editor', 'super_admin', 'check'])
        ->and($shipped['default_abilities'])->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])
        ->and($shipped['exclude'])->toBe([])
        ->and($shipped['exclude_panels'])->toBe([])
        ->and($shipped['panels'])->toBe([])
        ->and($shipped['custom'])->toBe([])
        ->and($shipped['overrides'])->toBe([])
        ->and($shipped['keys'])->toBe(['format' => '{folders}.{model}.{ability}', 'case' => 'kebab', 'ability_case' => null])
        ->and($shipped['ability_labels'])->toBe([])
        ->and($shipped['resolvers'])->toBe(['discovery' => null, 'keys' => null, 'groups' => null, 'labels' => null])
        ->and($shipped['editor'])->toBe(['layout' => 'matrix', 'compact' => false])
        ->and($shipped['super_admin'])->toBe(['role' => null])
        ->and($shipped['check'])->toBe(['accept' => []]);
});

it('merges the shipped file under its own key, and the test base says of its panels that they ask for nothing', function (): void {
    $merged = config('fin-protector');

    expect($merged['panels'])->toBe(['admin' => ['access' => false], 'staff' => ['access' => false]])
        ->and([...$merged, 'panels' => []])->toBe(finProtectorShippedConfig());
});

it('holds strings, booleans, nulls and arrays only, so a cached config can carry it', function (): void {
    $shipped = finProtectorShippedConfig();
    $leaves = 0;

    array_walk_recursive($shipped, function (mixed $value) use (&$leaves): void {
        $leaves++;

        expect($value === null || is_string($value) || is_bool($value))->toBeTrue();
    });

    expect($leaves)->toBe(16);
});

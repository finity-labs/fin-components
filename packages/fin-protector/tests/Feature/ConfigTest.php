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

it('ships the four keys this version reads, with the six basic abilities as the default', function (): void {
    $shipped = finProtectorShippedConfig();

    expect(array_keys($shipped))->toBe(['default_abilities', 'exclude', 'custom', 'overrides'])
        ->and($shipped['default_abilities'])->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])
        ->and($shipped['exclude'])->toBe([])
        ->and($shipped['custom'])->toBe([])
        ->and($shipped['overrides'])->toBe([]);
});

it('merges the shipped file under its own key', function (): void {
    expect(config('fin-protector'))->toBe(finProtectorShippedConfig());
});

it('holds strings and arrays only, so a cached config can carry it', function (): void {
    $shipped = finProtectorShippedConfig();
    $leaves = 0;

    array_walk_recursive($shipped, function (mixed $value) use (&$leaves): void {
        $leaves++;

        expect($value)->toBeString();
    });

    expect($leaves)->toBe(6);
});

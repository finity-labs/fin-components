<?php

declare(strict_types=1);

/**
 * Raw-text check: the needles are put together at run time, so this file
 * passes its own scan. The scan does not know what a comment is. Do not join
 * the fragments back into whole words.
 *
 * @return list<string>
 */
function finProtectorForeignNames(): array
{
    return ['shi'.'eld', 'bezhan'.'salleh'];
}

/**
 * The package's code, manifests and workflows. README.md, CHANGELOG.md,
 * LICENSE and docs/ are left out on purpose: docs may talk about other
 * packages.
 *
 * @return list<string>
 */
function finProtectorScannedFiles(): array
{
    $root = dirname(__DIR__, 2);
    $files = [];

    foreach (['composer.json', 'phpunit.xml', 'phpstan.neon', 'pint.json', 'testbench.yaml'] as $file) {
        if (is_file($root.'/'.$file)) {
            $files[] = $root.'/'.$file;
        }
    }

    foreach (['src', 'tests', 'config', 'resources', '.github'] as $directory) {
        if (! is_dir($root.'/'.$directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = $file->getPathname();
            }
        }
    }

    return $files;
}

it('names no other access-control package in code, manifests or workflows', function (): void {
    $files = finProtectorScannedFiles();

    expect($files)->toContain(dirname(__DIR__, 2).'/composer.json')
        ->and($files)->toContain(__FILE__);

    $offenders = [];

    foreach ($files as $path) {
        $contents = strtolower((string) file_get_contents($path));

        foreach (finProtectorForeignNames() as $needle) {
            if (str_contains($contents, $needle)) {
                $offenders[] = $path;
            }
        }
    }

    expect($offenders)->toBe([]);
});

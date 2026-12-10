<?php

declare(strict_types=1);

/**
 * Raw-text check over the classes that read declarations and panels. The
 * scan does not know what a comment is, so a docblock that spells one of
 * these out fails it too.
 *
 * @return array<string, string>
 */
function finProtectorRegistrySources(): array
{
    $sources = [];

    foreach (glob(dirname(__DIR__, 3).'/src/Registry/*.php') ?: [] as $file) {
        $sources[basename($file)] = (string) file_get_contents($file);
    }

    return $sources;
}

it('reads declarations without building the attribute, asking what is callable, or booting a panel', function (): void {
    $sources = finProtectorRegistrySources();

    expect($sources)->toHaveKey('DeclarationReader.php');

    $offenders = [];

    foreach ($sources as $file => $source) {
        foreach (['newInstance', 'IS_INSTANCEOF', 'is_callable', 'bootCurrentPanel'] as $needle) {
            if (str_contains($source, $needle)) {
                $offenders[] = $file.': '.$needle;
            }
        }
    }

    expect($offenders)->toBe([]);
});

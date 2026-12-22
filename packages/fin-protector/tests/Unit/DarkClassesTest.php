<?php

declare(strict_types=1);

/**
 * The colour classes that read the same in light and in dark mode, so they
 * need no dark partner, by their whole name. Each is Filament's primary at
 * 500, which Filament's own components also use on a dark page.
 *
 * @return array<string, string>
 */
function finProtectorColoursForBothModes(): array
{
    return [
        // The Roles list's share bar, on its gray track.
        'bg-primary-500' => 'reads on both',
        // The focus ring of a mark and of the Shared icon: the shade Filament's own focus rings take in dark mode.
        'focus-visible:ring-primary-500' => 'reads on both',
    ];
}

/**
 * Every class attribute of the package's views, as text: `class`,
 * `x-bind:class` and `:class`. A Blade expression inside one is read as text,
 * so both branches of a `$compact ? … : …` are in it.
 *
 * @return list<array{file: string, line: int, value: string}>
 */
function finProtectorClassAttributes(): array
{
    $root = dirname(__DIR__, 2);
    $attributes = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/resources/views', FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        $contents = (string) file_get_contents($file->getPathname());

        preg_match_all('/(?<![\w:.-])(?:x-bind:|:)?class="([^"]*)"/', $contents, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[1] as [$value, $offset]) {
            $attributes[] = [
                'file' => substr($file->getPathname(), strlen($root) + 1),
                'line' => substr_count(substr($contents, 0, $offset), "\n") + 1,
                'value' => $value,
            ];
        }
    }

    return $attributes;
}

/**
 * A class that sets a colour from Tailwind's or Filament's palette, white or
 * black, with or without a shade and an opacity: its kind (`text`, `bg`,
 * `border`, `ring`, `divide`, `fill`, `stroke`, `outline`), whether it is
 * under `dark:`, and its other variants. Null for any other class, such as
 * `text-xs` or `border-2`.
 *
 * @return array{kind: string, dark: bool, variants: string}|null
 */
function finProtectorColourClass(string $class): ?array
{
    $variants = explode(':', trim($class, '!'));
    $utility = array_pop($variants);
    $colours = 'white|black|gray|slate|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|primary|danger|success|warning|info';

    if (preg_match('/^(text|bg|border(?:-[xytrblse])?|ring|divide|fill|stroke|outline)-(?:'.$colours.')(?:-\d{2,3})?(?:\/(?:\d+|\[[^\]]+\]))?$/', $utility, $match) !== 1) {
        return null;
    }

    $others = array_values(array_filter($variants, fn (string $variant): bool => $variant !== 'dark'));
    sort($others);

    return [
        'kind' => explode('-', $match[1])[0],
        'dark' => in_array('dark', $variants, true),
        'variants' => implode(':', $others),
    ];
}

it('gives every colour class in the views a dark class of the same kind in the same class attribute', function (): void {
    $kinds = [];
    $allowedSeen = [];
    $missing = [];

    foreach (finProtectorClassAttributes() as $attribute) {
        $classes = preg_split('/[\s\'"{}(),?|]+/', $attribute['value'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $parsed = [];

        foreach ($classes as $class) {
            $colour = finProtectorColourClass($class);

            if ($colour !== null) {
                $parsed[$class] = $colour;
                $kinds[$colour['kind']] = true;
            }
        }

        foreach ($parsed as $class => $colour) {
            if ($colour['dark']) {
                continue;
            }

            if (array_key_exists($class, finProtectorColoursForBothModes())) {
                $allowedSeen[$class] = true;

                continue;
            }

            $partners = array_filter($parsed, fn (array $other): bool => $other['dark'] && $other['kind'] === $colour['kind'] && $other['variants'] === $colour['variants']);

            if ($partners === []) {
                $missing[] = $attribute['file'].':'.$attribute['line'].' '.$class;
            }
        }
    }

    // The scan reads the views: it met colour classes of the four kinds they use, and every colour allowed by name is still in them.
    expect(array_keys($kinds))->toContain('text', 'bg', 'border', 'ring')
        ->and(array_keys($allowedSeen))->toEqualCanonicalizing(array_keys(finProtectorColoursForBothModes()))
        ->and($missing)->toBe([]);
});

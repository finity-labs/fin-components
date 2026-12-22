<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Editor;

use FinityLabs\FinProtector\Enums\TreeLayout;

/**
 * The config's two editor settings, read in one place, so the screen and
 * the registry's findings never disagree. A value it does not know draws
 * the matrix, or Filament's spacing, and is one of its problems. Null, or
 * a setting left out, is the default and no problem: a file published
 * before the settings has none. It keeps nothing and reads the config on
 * every call.
 */
final class EditorSettings
{
    public const LAYOUT_EXPECTED = 'matrix, list, cards or a TreeLayout case';

    public const COMPACT_EXPECTED = 'true or false';

    /**
     * The layout the config names, as a case or as its value, else the
     * matrix.
     */
    public function layout(): TreeLayout
    {
        $layout = $this->settings()['layout'] ?? null;

        if ($layout instanceof TreeLayout) {
            return $layout;
        }

        return (is_string($layout) ? TreeLayout::tryFrom($layout) : null) ?? TreeLayout::Matrix;
    }

    /**
     * Whether the config asks for the tighter spacing: only for true.
     */
    public function isCompact(): bool
    {
        return ($this->settings()['compact'] ?? null) === true;
    }

    /**
     * What is wrong with the two settings, as [field, expected] pairs.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function problems(): array
    {
        $settings = config('fin-protector.editor');

        if ($settings === null) {
            return [];
        }

        if (! is_array($settings)) {
            return [['editor', 'array']];
        }

        $problems = [];
        $layout = $settings['layout'] ?? null;

        if ($layout !== null && ! $layout instanceof TreeLayout && ! (is_string($layout) && TreeLayout::tryFrom($layout) !== null)) {
            $problems[] = ['editor.layout', self::LAYOUT_EXPECTED];
        }

        $compact = $settings['compact'] ?? null;

        if ($compact !== null && ! is_bool($compact)) {
            $problems[] = ['editor.compact', self::COMPACT_EXPECTED];
        }

        return $problems;
    }

    /**
     * The names under editor that are neither of the two, which would
     * otherwise do nothing in silence.
     *
     * @return list<string>
     */
    public function unknown(): array
    {
        $settings = config('fin-protector.editor');

        if (! is_array($settings)) {
            return [];
        }

        return array_map(strval(...), array_values(array_diff(array_keys($settings), ['layout', 'compact'])));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function settings(): array
    {
        $settings = config('fin-protector.editor');

        return is_array($settings) ? $settings : [];
    }
}

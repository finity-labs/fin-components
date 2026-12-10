<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use Filament\Facades\Filament;
use Filament\Panel;

/**
 * Statics of a class may read its plugin or its configuration, so whoever
 * asks a class something does it with that class's panel current and no
 * configuration key, and whatever was current comes back afterwards. The
 * panel is never booted here: Filament boots one panel per request, and it
 * has to be the request's own.
 */
final class PanelContext
{
    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     *
     * @return TReturn
     */
    public function within(Panel $panel, callable $callback): mixed
    {
        $previousPanel = Filament::getCurrentPanel();
        $previousResourceKey = Filament::getCurrentResourceConfigurationKey();
        $previousPageKey = Filament::getCurrentPageConfigurationKey();

        Filament::setCurrentPanel($panel);
        Filament::setCurrentResourceConfigurationKey(null);
        Filament::setCurrentPageConfigurationKey(null);

        try {
            return $callback();
        } finally {
            Filament::setCurrentPanel($previousPanel);
            Filament::setCurrentResourceConfigurationKey($previousResourceKey);
            Filament::setCurrentPageConfigurationKey($previousPageKey);
        }
    }
}

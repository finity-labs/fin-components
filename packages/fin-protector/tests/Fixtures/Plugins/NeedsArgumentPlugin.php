<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Plugins;

use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * The method has the right name and needs an argument nobody passes.
 */
final class NeedsArgumentPlugin implements Plugin
{
    public function getId(): string
    {
        return 'needs-argument';
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}

    /** @return array<string, array<string, string>> */
    public function getCustomPermissions(Panel $panel): array
    {
        return [$panel->getId().'.never.read' => ['label' => 'Never read']];
    }
}

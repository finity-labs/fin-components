<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Plugins;

use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * The method has the right name and cannot be called from outside.
 */
final class ProtectedMethodPlugin implements Plugin
{
    public function getId(): string
    {
        return 'protected-method';
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}

    /** @return array<string, array<string, string>> */
    protected function getCustomPermissions(): array
    {
        return ['never.read' => ['label' => 'Never read']];
    }
}

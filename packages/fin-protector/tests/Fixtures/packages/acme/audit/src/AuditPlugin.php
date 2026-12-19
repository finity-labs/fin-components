<?php

declare(strict_types=1);

namespace Acme\Audit;

use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * The plugin of a third-party package, with one custom permission of its
 * own. It imports nothing from this package.
 */
class AuditPlugin implements Plugin
{
    public function getId(): string
    {
        return 'audit';
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}

    /**
     * @return array<string, array<string, string>>
     */
    public function getCustomPermissions(): array
    {
        return ['audit.export' => ['label' => 'Export the audit log']];
    }
}

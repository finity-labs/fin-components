<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Acme;

use Filament\Contracts\Plugin;
use Filament\Panel;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Pages\AuditLog;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Widgets\StorageUsage;

/**
 * Stands in for a third-party plugin. It imports nothing from this package.
 */
class AcmePlugin implements Plugin
{
    protected bool $hasExport = true;

    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'acme';
    }

    public function export(bool $condition = true): static
    {
        $this->hasExport = $condition;

        return $this;
    }

    public function register(Panel $panel): void
    {
        $panel
            ->resources([MediaResource::class])
            ->pages([AuditLog::class])
            ->widgets([StorageUsage::make(['disk' => 'public'])]);
    }

    public function boot(Panel $panel): void {}

    /**
     * @return array<string, array{label?: string, group?: string, description?: string}>
     */
    public function getCustomPermissions(): array
    {
        $permissions = [
            'acme.purge' => ['label' => 'Purge the media library', 'group' => 'Media', 'description' => 'Deletes every file'],
        ];

        if ($this->hasExport) {
            $permissions['acme.export'] = ['label' => 'Export media'];
        }

        return $permissions;
    }
}

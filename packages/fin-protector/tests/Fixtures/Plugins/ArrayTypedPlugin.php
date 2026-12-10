<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Plugins;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * A plugin whose method declares an array return type, as most will.
 */
final class ArrayTypedPlugin implements Plugin
{
    public function __construct(
        private readonly string $id,
        private readonly Closure $permissions,
    ) {}

    public function getId(): string
    {
        return $this->id;
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}

    public function getCustomPermissions(): array
    {
        return ($this->permissions)();
    }
}

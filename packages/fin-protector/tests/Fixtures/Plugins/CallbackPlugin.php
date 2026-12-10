<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Plugins;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * A plugin whose custom permissions are whatever the test's closure returns
 * or throws. It imports nothing from this package.
 */
final class CallbackPlugin implements Plugin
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

    /**
     * No return type, on purpose: a test may hand back anything.
     */
    public function getCustomPermissions()
    {
        return ($this->permissions)();
    }
}
